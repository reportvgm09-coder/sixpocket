<?php

use App\Models\Customer;
use App\Models\Message;
use App\WhatsApp\CloudApi;
use App\WhatsApp\SendFailed;
use App\WhatsApp\WhatsApp;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const HOOK_FROM = '919876543210';
const HOOK_USER = 'IN.13491208655302741918';

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    config(['services.whatsapp.phone_id' => '1055', 'services.whatsapp.app_secret' => 'shh', 'services.whatsapp.verify_token' => 'vt']);
    $this->club = readyClub();
    $this->club->update(['phone' => '+919811122233', 'whatsapp' => null]);
    $this->wa = fakeWhatsApp();
    $this->booking = bookingAt(station('Snooker 1'), '2026-12-10 20:00', phone: '+'.HOOK_FROM);
});

function hook(array $value, ?string $secret = 'shh', string $phoneId = '1055'): TestResponse
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [
        ['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneId]] + $value],
    ]]]]);

    return hookRaw($body, $secret === null ? null : 'sha256='.hash_hmac('sha256', $body, $secret));
}

function hookRaw(string $body, ?string $signature): TestResponse
{
    return test()->call('POST', '/api/whatsapp', server: array_filter([
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature,
    ]), content: $body);
}

function statusReport(string $status, array $with = []): TestResponse
{
    return hook(['statuses' => [$with + ['id' => 'wamid.X', 'status' => $status, 'timestamp' => (string) now()->getTimestamp(), 'recipient_id' => HOOK_FROM]]]);
}

function theyWrite(string $text, array $with = []): TestResponse
{
    static $n = 0;

    return hook(['messages' => [$with + ['from' => HOOK_FROM, 'id' => 'wamid.in'.(++$n), 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => $text]]]]);
}

function sentMessage(array $with = []): Message
{
    return Message::create($with + ['booking_id' => test()->booking->id, 'kind' => 'booked', 'status' => 'sent', 'wa_id' => 'wamid.X', 'sent_at' => now()]);
}

function hookCustomer(): Customer
{
    return test()->booking->customer->fresh();
}

it('answers Meta’s check only with the right token', function () {
    $ask = fn (string $token) => $this->get('/api/whatsapp?hub.mode=subscribe&hub.challenge=1158201444&hub.verify_token='.$token);
    expect($ask('vt')->assertOk()->getContent())->toBe('1158201444');
    $ask('no')->assertForbidden();
    config(['services.whatsapp.verify_token' => '']);
    $ask('')->assertForbidden();
});

it('believes only reports signed by Meta', function () {
    $message = sentMessage();
    $value = ['statuses' => [['id' => 'wamid.X', 'status' => 'delivered', 'timestamp' => (string) now()->getTimestamp()]]];
    hook($value, secret: null)->assertForbidden();
    hook($value, secret: 'guess')->assertForbidden();
    hookRaw('{"altered":1}', 'sha256='.hash_hmac('sha256', '{}', 'shh'))->assertForbidden();
    config(['services.whatsapp.app_secret' => '']);
    hook($value, secret: '')->assertForbidden();
    expect($message->fresh()->status)->toBe('sent');
});

it('answers 200 to anything signed, however odd', function (string $body) {
    hookRaw($body, 'sha256='.hash_hmac('sha256', $body, 'shh'))->assertOk();
    expect($this->wa->replies)->toBe([]);
})->with(['not json', '[]', '{"entry":5}', '{"entry":[{"changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"1055"},"messages":[7,{"id":[],"text":"x","from":{}}],"statuses":["a",{"id":null}]}}]}]}']);

it('moves a message forward only', function (array $reports, string $end) {
    $message = sentMessage();
    foreach ($reports as $status) {
        statusReport($status)->assertOk();
    }
    expect($message->fresh()->status)->toBe($end);
})->with([
    [['sent', 'delivered', 'read'], 'read'], [['read', 'delivered', 'sent'], 'read'],
    [['delivered', 'failed'], 'delivered'], [['failed'], 'failed'], [['failed', 'sent'], 'failed'], [['nonsense'], 'sent'],
]);

it('finds a message by our reference, even before its id is known', function () {
    $message = sentMessage(['status' => 'sending', 'wa_id' => null]);
    statusReport('delivered', ['id' => 'wamid.NEW', 'biz_opaque_callback_data' => $message->id]);
    expect($message->fresh()->status)->toBe('delivered')->and($message->fresh()->wa_id)->toBe('wamid.NEW');
});

it('corrects one we heard no answer about, and explains a failure', function () {
    $message = sentMessage(['status' => 'failed', 'reason' => SendFailed::NO_ANSWER]);
    statusReport('sent');
    expect($message->fresh()->status)->toBe('sent')->and($message->fresh()->reason)->toBeNull();

    statusReport('failed', ['errors' => [['code' => 131026, 'title' => 'x']]]);
    expect($message->fresh()->reason)->toBe("This number can't get WhatsApp messages.");
});

it('stops and starts messages, however it is typed', function () {
    theyWrite(' stop ')->assertOk();
    expect(hookCustomer()->messages_stopped_at)->not->toBeNull()
        ->and($this->wa->replies)->toBe([['to' => HOOK_FROM, 'text' => "You won't get booking messages any more. Reply START to get them again."]]);
    theyWrite('Start');
    expect(hookCustomer()->messages_stopped_at)->toBeNull()
        ->and($this->wa->replies[1]['text'])->toBe("You'll get booking messages again.");
});

it('stops messages for someone whose number is hidden', function () {
    sentMessage();
    statusReport('delivered', ['recipient_id' => null, 'recipient_user_id' => HOOK_USER]);
    expect(hookCustomer()->whatsapp_user_id)->toBe(HOOK_USER);

    theyWrite('STOP', ['from' => null, 'from_user_id' => HOOK_USER]);
    expect(hookCustomer()->messages_stopped_at)->not->toBeNull()->and($this->wa->replies[0]['to'])->toBe(HOOK_USER);
});

it('answers STOP from a stranger, harmlessly', function () {
    theyWrite('STOP', ['from' => '14155550100'])->assertOk();
    theyWrite('STOP', ['from' => '919800000077'])->assertOk();
    expect($this->wa->replies)->toHaveCount(2)->and(Customer::whereNotNull('messages_stopped_at')->count())->toBe(0);
});

it('answers anything else once a day', function () {
    theyWrite('Is a table free?');
    theyWrite('hello?');
    theyWrite('hello', ['from' => '919800000077']);
    expect(array_column($this->wa->replies, 'to'))->toBe([HOOK_FROM, '919800000077'])
        ->and($this->wa->replies[0]['text'])->toBe('This number only sends booking messages. Please call or WhatsApp us on +91 98111 22233.');
    $this->travel(25)->hours();
    theyWrite('hi', ['type' => 'image', 'text' => null]);
    expect($this->wa->replies)->toHaveCount(3);
});

it('ignores repeats, other numbers and old chatter, but not an old STOP', function () {
    theyWrite('hi', ['id' => 'wamid.same']);
    theyWrite('STOP', ['id' => 'wamid.same']);
    hook(['messages' => [['from' => HOOK_FROM, 'id' => 'wamid.o', 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => 'STOP']]]], phoneId: '999');
    theyWrite('hi', ['from' => '919800000077', 'timestamp' => (string) now()->subHours(25)->getTimestamp()]);
    expect($this->wa->replies)->toHaveCount(1)->and(hookCustomer()->messages_stopped_at)->toBeNull();

    // Meta repeats what it couldn't deliver for days: a STOP still counts
    theyWrite('STOP', ['timestamp' => (string) now()->subDays(2)->getTimestamp()]);
    expect(hookCustomer()->messages_stopped_at)->not->toBeNull();
});

it('still stops messages when the answer can’t be sent', function () {
    config(['services.whatsapp.token' => 't']);
    app()->bind(WhatsApp::class, CloudApi::class);
    Http::fake(['*' => Http::response([], 500)]);
    theyWrite('STOP')->assertOk();
    expect(hookCustomer()->messages_stopped_at)->not->toBeNull();
});

it('replies to a hidden number by user id', function () {
    config(['services.whatsapp.token' => 't']);
    Http::fake(['*' => Http::response(['messages' => [['id' => 'a']]])]);
    app(CloudApi::class)->reply(HOOK_USER, 'x');
    Http::assertSent(fn (HttpRequest $r) => $r['recipient'] === HOOK_USER && ! isset($r['to']));
});

it('still sends login codes to someone who stopped messages', function () {
    $ravi = signInMember(HOOK_FROM);
    $ravi->update(['messages_stopped_at' => now()]);
    $this->flushSession();
    $sms = fakeSms();
    $this->withCookie('member', 'none')->post('/member/login', ['phone' => HOOK_FROM]);
    expect($sms->sent)->toHaveCount(1)->and($this->wa->sent)->toBe([]);
});

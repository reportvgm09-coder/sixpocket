<?php

use App\WhatsApp\CloudApi;
use App\WhatsApp\SendFailed;
use App\WhatsApp\Template;
use App\WhatsApp\WhatsApp;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SECRET_TOKEN = 'EAAsecret-token';

beforeEach(function () {
    config(['services.whatsapp' => [
        'token' => SECRET_TOKEN, 'phone_id' => '1055', 'app_secret' => 'shh', 'verify_token' => 'vt',
        'version' => 'v26.0', 'url' => 'https://graph.facebook.com',
    ]]);
});

function waSend(Template $template, ?string $reference = null): string
{
    return app(CloudApi::class)->send('+919876543210', $template, $reference);
}

function waFailure(): SendFailed
{
    try {
        waSend(Template::reminder('Ravi', '7:00 PM', 'Snooker 1', 'Sat 26 Dec', 'SP-7K2M?k=481516'));
    } catch (SendFailed $e) {
        return $e;
    }
    throw new RuntimeException('Expected it to fail.');
}

function waAnswers(int $status, ?int $code = null): void
{
    Http::fake(['*' => Http::response($code ? ['error' => ['code' => $code, 'message' => 'x '.SECRET_TOKEN]] : [], $status)]);
}

it('sends a message as Meta asks', function () {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.A']]])]);

    expect(waSend(Template::reminder('Ravi', '7:00 PM', 'Snooker 1', 'Sat 26 Dec', 'SP-7K2M?k=abc')))->toBe('wamid.A');

    $text = fn (string $value) => ['type' => 'text', 'text' => $value];
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v26.0/1055/messages'
        && $r->hasHeader('Authorization', 'Bearer '.SECRET_TOKEN)
        && $r->data() === [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => '919876543210', 'type' => 'template',
            'template' => ['name' => 'booking_reminder', 'language' => ['code' => 'en'], 'components' => [
                ['type' => 'header', 'parameters' => [$text('7:00 PM')]],
                ['type' => 'body', 'parameters' => [$text('Ravi'), $text('Snooker 1'), $text('Sat 26 Dec')]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$text('SP-7K2M?k=abc')]],
            ]],
        ]);
});

it('fills in each booking message', function (Template $template, string $name, string $header, array $body, ?string $link) {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.B']]])]);
    waSend($template, 'ref-1');

    Http::assertSent(function (Request $r) use ($name, $header, $body, $link) {
        $parts = collect($r['template']['components'])->keyBy('type');

        return $r['template']['name'] === $name && $r['biz_opaque_callback_data'] === 'ref-1'
            && $parts['header']['parameters'][0]['text'] === $header
            && array_column($parts['body']['parameters'], 'text') === $body
            && ($parts['button']['parameters'][0]['text'] ?? null) === $link;
    });
})->with([
    'confirmed' => fn () => [Template::confirmed('Ravi', 'SP-7K2M', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM', '₹360', 15, 'SP-7K2M?k=abc'), 'booking_confirmed', 'SP-7K2M', ['Ravi', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM', '₹360', '15'], 'SP-7K2M?k=abc'],
    'reminder' => fn () => [Template::reminder('Ravi', '7:00 PM', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM', 'SP-7K2M?k=abc'), 'booking_reminder', '7:00 PM', ['Ravi', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM'], 'SP-7K2M?k=abc'],
    'changed' => fn () => [Template::changed('Ravi', 'SP-7K2M', 'Snooker 2', 'Sat 26 Dec, 7:30 to 8:30 PM', 'SP-7K2M?k=abc'), 'booking_changed', 'SP-7K2M', ['Ravi', 'Snooker 2', 'Sat 26 Dec, 7:30 to 8:30 PM'], 'SP-7K2M?k=abc'],
    'cancelled' => fn () => [Template::cancelled('Ravi', 'SP-7K2M', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM'), 'booking_cancelled', 'SP-7K2M', ['Ravi', 'Snooker 1', 'Sat 26 Dec, 7:00 to 8:00 PM'], null],
]);

it('puts every value on one line, as WhatsApp requires', function () {
    expect(Template::changed("Ra\nvi\t K", 'SP-7K2M', 'Snooker      2', 'x', 'y')->body)->toBe(['Ra vi K', 'Snooker 2', 'x']);
});

it('says what went wrong and whether to try again', function (int $status, ?int $code, string $kind, string $reason, bool $everyone) {
    waAnswers($status, $code);
    $e = waFailure();

    expect($e->kind)->toBe($kind)->and($e->reason)->toContain($reason)->and($e->everyone)->toBe($everyone)
        ->and((string) $e)->not->toContain(SECRET_TOKEN);
})->with([
    'server trouble' => [503, null, SendFailed::RETRY, 'WhatsApp is having trouble', true],
    'too fast' => [400, 130429, SendFailed::RETRY, 'WhatsApp is having trouble', true],
    'too fast, plain' => [429, null, SendFailed::RETRY, 'WhatsApp is having trouble', true],
    'not on WhatsApp' => [400, 131026, SendFailed::NEVER, "can't get WhatsApp messages", false],
    'expired token' => [401, 190, SendFailed::NEVER, 'access', true],
    'no payment card' => [400, 131042, SendFailed::NEVER, 'payment', true],
    'unknown template' => [404, 132001, SendFailed::NEVER, 'message text', true],
    'anything else' => [400, 100, SendFailed::NEVER, '100', true],
]);

it('knows a message that never left from one that may have arrived', function (string $cause, string $kind) {
    Http::fake(fn () => throw new ConnectionException('cURL error', 0, new $cause('x', new PsrRequest('POST', '/'))));

    expect(waFailure()->kind)->toBe($kind);
})->with([
    "couldn't connect" => [ConnectException::class, SendFailed::RETRY],
    'timed out connecting' => [ConnectTimeoutException::class, SendFailed::RETRY],
    'timed out waiting' => [NetworkTimeoutException::class, SendFailed::UNKNOWN],
    'cut off' => [NetworkException::class, SendFailed::UNKNOWN],
]);

it('treats an answer without an id as unknown', function () {
    Http::fake(['*' => Http::response('hello')]);
    expect(waFailure()->kind)->toBe(SendFailed::UNKNOWN);
});

it('is ready only on the website with every setting', function () {
    expect(app(CloudApi::class)->ready())->toBeTrue()->and(app(WhatsApp::class))->toBeInstanceOf(CloudApi::class);
    foreach (['token', 'phone_id', 'app_secret', 'verify_token'] as $key) {
        $was = config("services.whatsapp.{$key}");
        config(["services.whatsapp.{$key}" => '']);
        expect(app(CloudApi::class)->ready())->toBeFalse();
        config(["services.whatsapp.{$key}" => $was]);
    }
    config(['sixpocket.mode' => 'hub']);
    expect(app(CloudApi::class)->ready())->toBeFalse();
});

it('sends a plain reply', function () {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.C']]])]);
    app(CloudApi::class)->reply('919876543210', 'Hello');

    Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['to'] === '919876543210' && $r['text'] === ['preview_url' => false, 'body' => 'Hello']);
});

<?php

use App\Sms\Fast2Sms;
use App\Sms\Sms;
use App\Sms\SmsFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SMS_KEY = 'fast2sms-secret-key';

beforeEach(function () {
    config(['services.sms' => ['key' => SMS_KEY, 'sender_id' => 'SIXPKT', 'message_id' => '184512', 'url' => 'https://www.fast2sms.com']]);
});

function smsFailure(): SmsFailed
{
    try {
        app(Fast2Sms::class)->sendCode('+919876543210', '481516');
    } catch (SmsFailed $e) {
        expect($e->getMessage())->not->toContain(SMS_KEY)->not->toContain('481516')->not->toContain('9876543210')
            ->and($e->getPrevious())->toBeNull();

        return $e;
    }
    throw new RuntimeException('Expected it to fail.');
}

it('sends the code on the registered route', function () {
    Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'abc', 'message' => ['SMS sent successfully.']])]);

    app(Sms::class)->sendCode('+919876543210', '481516');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://www.fast2sms.com/dev/bulkV2'
        && $r->header('authorization') === [SMS_KEY] && $r->isJson()
        && $r->data() === [
            'route' => 'dlt', 'sender_id' => 'SIXPKT', 'message' => '184512',
            'variables_values' => '481516', 'flash' => 0, 'numbers' => '9876543210',
        ]);
});

it('counts a refusal inside a normal answer as a failure', function (array $answer) {
    Http::fake(['*' => Http::response($answer)]);
    expect(smsFailure()->everyone)->toBeTrue();
})->with([
    [['return' => false, 'status_code' => 416, 'message' => 'x '.SMS_KEY]],
    [['return' => false, 'message' => 'no']],
    [['status_code' => 412, 'message' => 'no']],
]);

it('knows what is about one number and what stops every code', function (int $code, bool $everyone, string $reason) {
    Http::fake(['*' => Http::response(['return' => false, 'status_code' => $code, 'message' => 'x '.SMS_KEY], 400)]);

    expect(smsFailure())->everyone->toBe($everyone)->reason->toContain($reason);
})->with([
    [411, false, 'number'], [427, false, 'opted out'], [995, false, 'number'],
    [412, true, 'key'], [413, true, 'key'], [414, true, 'server'], [416, true, 'balance'],
    [406, true, 'sender name'], [424, true, 'registered text'], [425, true, 'registered text'],
    [996, true, 'papers'], [999, true, 'first payment'], [777, true, '777'],
]);

it('sends once when no answer comes, or an unclear one', function () {
    Http::fake(['*' => fn () => throw new ConnectionException('timed out '.SMS_KEY)]);
    expect(smsFailure()->everyone)->toBeTrue();
});

it('does not take a page that is not an answer for success', function () {
    Http::fake(['*' => Http::response('<html>Maintenance</html>')]);
    expect(smsFailure())->toBeInstanceOf(SmsFailed::class);
    Http::assertSentCount(1);
});

it('is ready only on the website with every setting', function () {
    expect(app(Sms::class)->ready())->toBeTrue();
    foreach (['key', 'sender_id', 'message_id'] as $missing) {
        $was = config("services.sms.{$missing}");
        config(["services.sms.{$missing}" => '']);
        expect(app(Sms::class)->ready())->toBeFalse();
        config(["services.sms.{$missing}" => $was]);
    }
    config(['sixpocket.mode' => 'hub']);
    expect(app(Sms::class)->ready())->toBeFalse();
});

it('tries a text from the command line, and says what went wrong', function () {
    $sms = fakeSms();
    $this->artisan('sms:test', ['number' => '98765 43210'])->expectsOutputToContain('Sent')->assertSuccessful();
    expect($sms->sent)->toBe([['phone' => '+919876543210', 'code' => '123456']]);

    $sms->fails = new SmsFailed('The SMS account has no balance left.');
    $this->artisan('sms:test', ['number' => '9876543210'])->expectsOutputToContain('no balance left')->assertFailed();
    $this->artisan('sms:test', ['number' => '12'])->expectsOutputToContain('10-digit')->assertFailed();

    $sms->ready = false;
    $this->artisan('sms:test', ['number' => '9876543210'])->expectsOutputToContain('SMS_API_KEY')->assertFailed();
    expect($sms->sent)->toHaveCount(1);
});

it('leaves the key out of the club PC installer', function () {
    expect(config('nativephp.cleanup_env_keys'))->toContain('SMS_*');
});

it('has the text to register, and every setting, in the guide', function () {
    $guide = file_get_contents(base_path('docs/sms-setup.md'));
    $minutes = config('sixpocket.members.code_minutes');

    expect($guide)->toContain("```text\n{#numeric#} is your code to sign in to The Six Pocket. It works for {$minutes} minutes. Don't share it with anyone.\n```")
        ->toContain('`SMS_API_KEY`')->toContain('`SMS_SENDER_ID`')->toContain('`SMS_MESSAGE_ID`')->toContain('php artisan sms:test');
});

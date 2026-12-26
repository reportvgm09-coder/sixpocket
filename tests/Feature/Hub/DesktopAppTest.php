<?php

use App\Hub\LocalAppKey;
use App\Hub\NativeSecretBox;
use App\Hub\SecretBox;
use App\Livewire\Counter;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Providers\NativeAppServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Native\Desktop\Facades\ChildProcess;
use Native\Desktop\Facades\Shell;
use Native\Desktop\Facades\Window;
use Native\Desktop\Windows\PendingOpenWindow;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 19:00'));
    $this->club = readyClub();
});

/**
 * The club PC: hub mode, paired, signed in as the given login.
 */
function onThePc(User $user): void
{
    pcState(['lastContactAt' => now()->toImmutable()]);
    test()->actingAs($user);
}

it('opens one full-screen counter window that staff cannot close, at sign-in, with the sync running', function () {
    Http::fake(); // the desktop shell's own API
    Window::fake()->alwaysReturnWindows([$window = new PendingOpenWindow('main')]);
    $processes = ChildProcess::fake();

    (new NativeAppServiceProvider)->boot();

    Window::assertOpenedCount(1);
    Window::assertOpened('main');
    expect($window->toArray())->toMatchArray([
        'id' => 'main',
        'url' => url('/counter'),
        'kiosk' => true,
        'closable' => false,
        'minimizable' => false,
        'suppressNewWindows' => true,
        'preventLeaveDomain' => true,
    ]);

    $processes->assertArtisan(fn (array|string $cmd, string $alias, ?array $env = null, ?bool $persistent = null, mixed ...$rest) => $cmd === ['sixpocket:sync', '--loop'] && $alias === 'sync' && $persistent === true);
    $processes->assertArtisan(fn (array|string $cmd, string $alias, ?array $env = null, ?bool $persistent = null, mixed ...$rest) => $cmd === ['sixpocket:lights', '--loop'] && $alias === 'lights' && $persistent === true);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'app/open-at-login') && $request['open'] === true);
});

it('keeps NativePHP internal routes closed on the website', function () {
    $this->get('/_native/api/health')->assertForbidden();
    $this->postJson('/_native/api/events', ['event' => 'anything'])->assertForbidden();
    $this->postJson('/_native/api/booted')->assertForbidden();
});

it('opens WhatsApp and Maps links in the PC browser and refuses others', function () {
    $shell = Shell::fake();
    onThePc(User::factory()->staff($this->club)->create());

    $this->postJson('/hub/open', ['url' => 'https://wa.me/?text=Invoice'])->assertNoContent();
    $shell->assertOpenedExternal('https://wa.me/?text=Invoice');
    $this->postJson('/hub/open', ['url' => 'https://www.google.com/maps/place/x'])->assertNoContent();
    $this->postJson('/hub/open', ['url' => 'https://www.sixpocket.in/i/abc'])->assertNoContent();

    $this->postJson('/hub/open', ['url' => 'https://example.com/'])->assertStatus(422);
    $this->postJson('/hub/open', ['url' => 'http://wa.me/'])->assertStatus(422);
    $this->postJson('/hub/open', ['url' => 'file:///C:/Windows/System32/cmd.exe'])->assertStatus(422);
    $this->postJson('/hub/open', ['url' => 'https://wa.me.example.com/'])->assertStatus(422);
});

it('refuses the PC routes on the website', function () {
    $this->actingAs(User::factory()->owner($this->club)->create());

    $this->postJson('/hub/open', ['url' => 'https://wa.me/'])->assertNotFound();
    $this->postJson('/hub/quit')->assertNotFound();
});

it('lets only the owner close the app', function () {
    Http::fake();
    onThePc(User::factory()->staff($this->club)->create());
    $this->postJson('/hub/quit')->assertForbidden();
    Livewire::test(Counter::class)->assertDontSee('Close app');

    onThePc($owner = User::factory()->owner($this->club)->create());
    Livewire::test(Counter::class)->assertSee('Close app');
    $this->postJson('/hub/quit')->assertNoContent();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'app/quit'));
});

it('creates the app key on first run and keeps it', function () {
    $dir = storage_path('framework/testing/app-key-'.uniqid());

    $first = LocalAppKey::ensure($dir);
    $second = LocalAppKey::ensure($dir);

    expect($first)->toStartWith('base64:')
        ->and(strlen(base64_decode(substr($first, 7))))->toBe(32)
        ->and($second)->toBe($first);

    File::deleteDirectory($dir);
});

it('uses the app key and the system keychain when running as the desktop app', function () {
    $dir = storage_path('framework/testing/app-key-'.uniqid());
    config(['nativephp-internal.running' => true, 'sixpocket.hub.user_data_path' => $dir, 'app.key' => null]);

    (new AppServiceProvider(app()))->register();

    expect(config('app.key'))->toBe(LocalAppKey::ensure($dir))
        ->and(app(SecretBox::class))->toBeInstanceOf(NativeSecretBox::class);

    File::deleteDirectory($dir);
});

it('starts SQLite transactions as IMMEDIATE on the PC', function () {
    expect(config('database.connections.sqlite.transaction_mode'))->toBe('DEFERRED');

    config(['sixpocket.mode' => 'hub', 'database.connections.nativephp' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    (new AppServiceProvider(app()))->boot();

    expect(config('database.connections.sqlite.transaction_mode'))->toBe('IMMEDIATE')
        ->and(config('database.connections.nativephp.transaction_mode'))->toBe('IMMEDIATE')
        ->and(config('database.connections.nativephp.busy_timeout'))->toBe(5000);
});

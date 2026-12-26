<?php

namespace App\Providers;

use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\ChildProcess;
use Native\Desktop\Facades\Window;

/**
 * The club PC's desktop app: one full-screen counter window that staff can't
 * close or hide, started when Windows signs in, with the sync and
 * the lights running beside it. Only the owner can close the app, from the counter's top bar.
 */
class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        Window::open('main')
            ->title('The Six Pocket counter')
            ->url(url('/counter'))
            ->kiosk()
            ->closable(false)
            ->minimizable(false)
            ->suppressNewWindows()
            ->preventLeaveDomain();

        App::openAtLogin(true);

        // Each is restarted by the app if it ever stops.
        ChildProcess::artisan(['sixpocket:sync', '--loop'], 'sync', persistent: true);
        ChildProcess::artisan(['sixpocket:lights', '--loop'], 'lights', persistent: true);
    }

    public function phpIni(): array
    {
        return [
            'memory_limit' => '256M',
        ];
    }
}

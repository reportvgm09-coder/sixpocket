<?php

namespace App\Printing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Printing through the desktop app. It calls the app's print address itself:
 * the toolkit's own System::print() says nothing when a print fails.
 */
final class NativePrinters implements Printers
{
    private const WAIT_SECONDS = 15;

    public function all(): array
    {
        try {
            $printers = $this->request()->get('system/printers')->json('printers');
        } catch (ConnectionException) {
            return [];
        }

        return collect($printers)->map(fn ($printer) => [
            'name' => (string) data_get($printer, 'name'),
            'label' => (string) (data_get($printer, 'displayName') ?: data_get($printer, 'name')),
        ])->values()->all();
    }

    public function print(string $printer, string $html): bool
    {
        try {
            return $this->request()->post('system/print', [
                'printer' => $printer,
                // The app loads this as a data: address without encoding it.
                'html' => rawurlencode($html),
                // The paper is the one set in the printer's Windows driver: an 80 mm roll.
                'settings' => ['silent' => true, 'margins' => ['marginType' => 'none'], 'usePrinterDefaultPageSize' => true],
            ])->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    private function request(): PendingRequest
    {
        return Http::asJson()
            ->baseUrl((string) config('nativephp-internal.api_url'))
            ->timeout(self::WAIT_SECONDS)
            ->withHeaders(['X-NativePHP-Secret' => (string) config('nativephp-internal.secret')]);
    }
}

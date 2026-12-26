<?php

namespace Tests\Support;

use App\Printing\Printers;

/**
 * Two printers that remember what they were given.
 */
final class FakePrinters implements Printers
{
    /** @var list<array{printer: string, html: string}> */
    public array $printed = [];

    public bool $fails = false;

    public function all(): array
    {
        return [['name' => 'POS-80', 'label' => 'POS-80'], ['name' => 'Kitchen-80', 'label' => 'Kitchen-80']];
    }

    public function print(string $printer, string $html): bool
    {
        if ($this->fails) {
            return false;
        }
        $this->printed[] = ['printer' => $printer, 'html' => $html];

        return true;
    }
}

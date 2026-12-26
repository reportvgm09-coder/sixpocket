<?php

namespace App\Printing;

use Illuminate\Support\Facades\DB;

/**
 * Which printer prints what, kept on the club PC only.
 */
final class PrinterSettings
{
    public const WHICH = ['bill', 'kitchen'];

    public function bill(): ?string
    {
        return $this->get('bill');
    }

    public function kitchen(): ?string
    {
        return $this->get('kitchen');
    }

    public function set(string $which, ?string $name): void
    {
        DB::table('hub_settings')->updateOrInsert(['key' => $this->key($which)], ['value' => $name]);
    }

    private function get(string $which): ?string
    {
        return DB::table('hub_settings')->where('key', $this->key($which))->value('value');
    }

    private function key(string $which): string
    {
        return $which.'_printer';
    }
}

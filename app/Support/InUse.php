<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Whether any row points at a setup row, so it can only be switched off or
 * hidden, never deleted (admin design, 11).
 */
final class InUse
{
    /**
     * @param  list<string>  $tables  tables with a $column pointing at the row
     */
    public static function by(string $column, int|string $id, array $tables): bool
    {
        foreach ($tables as $table) {
            if (DB::table($table)->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}

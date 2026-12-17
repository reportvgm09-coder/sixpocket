<?php

namespace App\Reports;

/**
 * Report downloads: plain CSV with rupee amounts to two places, no
 * thousands separators, so spreadsheets read them as numbers.
 */
final class Csv
{
    /**
     * @param  list<list<string|int|null>>  $rows
     */
    public static function write(array $rows): string
    {
        return implode('', array_map(fn (array $row) => implode(',', array_map(self::cell(...), $row))."\r\n", $rows));
    }

    /**
     * Quoted only when it has to be; text a spreadsheet would run as a
     * formula (=, +, @, or - not followed by a number) gets a leading '.
     */
    private static function cell(string|int|null $value): string
    {
        $value = (string) $value;
        if (preg_match('/^[=+@\t\r]|^-(?![\d.])/', $value)) {
            $value = "'".$value;
        }

        return preg_match('/[",\r\n]/', $value) ? '"'.str_replace('"', '""', $value).'"' : $value;
    }

    public static function rupees(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }
}

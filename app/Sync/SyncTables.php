<?php

namespace App\Sync;

/**
 * Which tables travel between the club PC and the website, and which way.
 */
final class SyncTables
{
    /** Written on the PC and sent up to the website. */
    public const UP = [
        'bookings', 'bills', 'play_sessions', 'session_segments', 'bill_lines',
        'payments', 'station_blocks', 'activity_log', 'invoice_counters', 'expenses', 'cash_counts',
    ];

    /** Written on the website and copied down to the PC, in foreign-key order. */
    public const DOWN = [
        'clubs', 'users', 'club_user', 'tax_categories', 'expense_categories', 'stations', 'rates',
        'menu_categories', 'menu_items', 'opening_hours', 'special_days',
    ];

    /** Columns that never leave the database they were written in. */
    public const OMIT = [
        'bookings' => ['created_ip'],
        'users' => ['remember_token'],
    ];

    public static function travels(string $table): bool
    {
        return in_array($table, self::UP, true) || in_array($table, self::DOWN, true);
    }
}

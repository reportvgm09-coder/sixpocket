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
        'payments', 'station_blocks', 'activity_log', 'invoice_counters', 'expenses', 'cash_counts', 'customers', 'credit_entries', 'memberships',
    ];

    /** Written on the website and copied down to the PC, in foreign-key order. */
    public const DOWN = [
        'clubs', 'users', 'club_user', 'tax_categories', 'expense_categories', 'stations', 'rates',
        'menu_categories', 'menu_items', 'opening_hours', 'special_days', 'credit_accounts',
    ];

    /** Written on either side, so the website logs its changes to these too. */
    public const BOTH = ['customers', 'bookings', 'credit_entries', 'memberships'];

    /** Rows that carry their customer with them instead of a local id. */
    public const CUSTOMER_LINKED = ['bookings', 'bills', 'credit_accounts', 'credit_entries', 'memberships'];

    /** Columns that never leave the database they were written in. */
    public const OMIT = [
        'bookings' => ['created_ip'],
        'users' => ['remember_token'],
        'customers' => ['messages_stopped_at', 'whatsapp_user_id'],
    ];

    public static function travels(string $table): bool
    {
        return in_array($table, self::UP, true) || in_array($table, self::DOWN, true);
    }
}

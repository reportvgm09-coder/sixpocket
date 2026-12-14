<?php

use Illuminate\Support\Facades\Schedule;

// Hostinger's cron runs `php artisan schedule:run` every minute.

// Bookings nobody checked in for, by their start time plus the grace period.
Schedule::command('bookings:mark-no-shows')->everyMinute()->withoutOverlapping();

// The privacy notice: customer details go 12 months after their last booking.
Schedule::command('customers:prune')->dailyAt('03:10');

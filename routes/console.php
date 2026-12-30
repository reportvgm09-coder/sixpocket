<?php

use App\Support\Mode;
use Illuminate\Support\Facades\Schedule;

// Hostinger's cron runs `php artisan schedule:run` every minute.

// Bookings nobody checked in for, by their start time plus the grace period.
Schedule::command('bookings:mark-no-shows')->everyMinute()->withoutOverlapping();

// Booking messages on WhatsApp, from the website only.
Schedule::command('messages:send')->everyMinute()->withoutOverlapping(5)->when(fn () => Mode::isCloud());

// The privacy notice: customer details go 12 months after their last booking.
Schedule::command('customers:prune')->dailyAt('03:10');

// Also in the notice: login codes go after a day, message records after 90.
Schedule::command('messages:prune')->dailyAt('03:20')->when(fn () => Mode::isCloud());

// What the website asked the club PC to do: a day, on both sides.
Schedule::command('sixpocket:prune-requests')->dailyAt('03:30');

// On the club PC: keep its database small. The website keeps everything.
Schedule::command('sixpocket:hub-prune')->dailyAt('04:10')->when(fn () => Mode::isHub());

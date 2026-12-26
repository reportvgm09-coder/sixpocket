<?php

namespace App\Filament\Pages;

use App\Booking\BookingRules as Rules;
use App\Models\Activity;
use App\Models\Club;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The booking rules and the counter's minimum charge (admin design, 9.6).
 * Start times stay every 30 minutes.
 */
class BookingRules extends SettingsPage
{
    protected static ?string $title = 'Booking rules';

    protected static ?int $navigationSort = 5;

    private const LENGTHS = [30, 60, 90, 120, 150, 180, 240];

    protected function fields(): array
    {
        $lengths = collect(self::LENGTHS)->mapWithKeys(fn (int $m) => [(string) $m => self::minutes($m)])->all();

        return [
            Section::make('Booking online')->schema([
                self::number('window_days', 'Customers can book this many days, today included', 1, 14),
                self::number('max_upcoming_per_phone', 'Upcoming bookings one mobile number can hold', 1, 10),
                CheckboxList::make('durations')->label('Booking lengths offered')
                    ->options($lengths)->columns(4)->required()->minItems(1),
                Select::make('min_minutes')->label('Shortest booking')->options($lengths)->required()
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        if (! in_array((string) $value, array_map('strval', (array) $get('durations')), true)) {
                            $fail('Pick one of the booking lengths offered.');
                        }
                    }),
                self::number('grace_minutes', 'A booked table waits this many minutes after the start, then it’s a no-show', 0, 60),
            ]),
            Section::make('At the counter')->schema([
                self::number('staff_window_days', 'Staff can book callers this many days ahead', 1, 60),
                self::number('walkin_hold_minutes', 'A walk-in with no end time holds the table this many minutes', 30, 240),
                self::number('billing_minimum_minutes', 'Shortest time charged, in minutes', 0, 120),
                self::number('credit_limit_rupees', 'The most a member with credit can owe (₹)', 0, 1000000),
            ]),
        ];
    }

    protected function load(): array
    {
        $club = Club::current();
        $rules = Rules::for($club);

        return [
            ...$club->only(['window_days', 'staff_window_days', 'max_upcoming_per_phone', 'grace_minutes', 'walkin_hold_minutes', 'billing_minimum_minutes']),
            'credit_limit_rupees' => intdiv((int) $club->credit_limit_paise, 100),
            'durations' => array_map('strval', $rules->durations),
            'min_minutes' => (string) $rules->minMinutes,
        ];
    }

    protected function store(array $data): void
    {
        $club = Club::current();
        $club->fill([
            ...array_map('intval', array_intersect_key($data, array_flip(['window_days', 'staff_window_days', 'max_upcoming_per_phone', 'grace_minutes', 'walkin_hold_minutes', 'billing_minimum_minutes', 'min_minutes']))),
            'credit_limit_paise' => (int) $data['credit_limit_rupees'] * 100,
            'durations' => implode(',', Rules::parseDurations(implode(',', (array) $data['durations']))),
        ]);
        $fields = array_keys($club->getDirty());
        $club->save();

        if ($fields !== []) {
            Activity::record('booking_rules.changed', $club, auth()->user(), ['fields' => $fields]);
        }
    }

    private static function number(string $name, string $label, int $min, int $max): TextInput
    {
        return TextInput::make($name)->label($label)->integer()->required()->minValue($min)->maxValue($max);
    }

    private static function minutes(int $m): string
    {
        return match (true) {
            $m < 60 => "{$m} min",
            $m % 60 === 0 => ($m / 60).' h',
            default => intdiv($m, 60).' h '.($m % 60).' min',
        };
    }
}

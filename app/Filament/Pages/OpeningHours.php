<?php

namespace App\Filament\Pages;

use App\Booking\BookingsOutsideHours;
use App\Models\Activity;
use App\Models\Club;
use App\Models\OpeningHour;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

/**
 * The usual hours, one row per weekday (admin design, 9.5). Closing at or
 * before opening means the night runs past midnight.
 */
class OpeningHours extends SettingsPage
{
    protected static ?string $title = 'Opening hours';

    protected static ?int $navigationSort = 3;

    /** Monday first; the stored weekday is 0 for Sunday. */
    private const WEEK = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];

    /**
     * Every half hour of the day, "18:30" => "6:30 PM".
     *
     * @return array<string, string>
     */
    public static function halfHours(): array
    {
        $times = [];
        foreach (range(0, 47) as $i) {
            $time = sprintf('%02d:%02d', intdiv($i, 2), ($i % 2) * 30);
            $times[$time] = date('g:i A', strtotime("2000-01-01 {$time}"));
        }

        return $times;
    }

    protected function fields(): array
    {
        $times = self::halfHours();

        return collect(self::WEEK)->map(fn (string $name, int $weekday) => Fieldset::make($name)->schema([
            Toggle::make("days.{$weekday}.closed")->label('Closed')->live()->columnSpanFull(),
            Select::make("days.{$weekday}.opens_at")->label('Opens')->options($times)
                ->hidden(fn (Get $get) => (bool) $get("days.{$weekday}.closed"))
                ->required(fn (Get $get) => ! $get("days.{$weekday}.closed")),
            Select::make("days.{$weekday}.closes_at")->label('Closes')->options($times)
                ->helperText('Before opening time means after midnight.')
                ->hidden(fn (Get $get) => (bool) $get("days.{$weekday}.closed"))
                ->required(fn (Get $get) => ! $get("days.{$weekday}.closed"))
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get, $weekday) {
                    if ($value !== null && $value === $get("days.{$weekday}.opens_at")) {
                        $fail('Closing can’t be the same as opening.');
                    }
                }),
        ])->columns(2))->values()->all();
    }

    protected function below(): array
    {
        // worked out when shown, so the list follows a save
        return [View::make('filament.bookings-outside-hours')
            ->viewData(fn () => ['bookings' => BookingsOutsideHours::for(Club::current(), now())])
            ->visible(fn () => BookingsOutsideHours::for(Club::current(), now())->isNotEmpty())];
    }

    protected function load(): array
    {
        $rows = OpeningHour::where('club_id', Club::current()->id)->get()->keyBy('weekday');

        return ['days' => collect(self::WEEK)->map(fn (string $name, int $weekday) => [
            'closed' => (bool) ($rows[$weekday]->closed ?? false),
            'opens_at' => self::hhmm($rows[$weekday]->opens_at ?? '11:00'),
            'closes_at' => self::hhmm($rows[$weekday]->closes_at ?? '01:00'),
        ])->all()];
    }

    protected function store(array $data): void
    {
        $club = Club::current();
        $changed = [];

        foreach (self::WEEK as $weekday => $name) {
            $day = $data['days'][$weekday] ?? [];
            $row = OpeningHour::firstOrNew(['club_id' => $club->id, 'weekday' => $weekday]);
            $closed = (bool) ($day['closed'] ?? false);
            $row->fill([
                'closed' => $closed,
                'opens_at' => $closed ? ($row->opens_at ?? null) : $day['opens_at'],
                'closes_at' => $closed ? ($row->closes_at ?? null) : $day['closes_at'],
            ]);
            // the stored time may carry seconds; compare as HH:MM
            foreach (['opens_at', 'closes_at'] as $column) {
                if ($row->isDirty($column) && self::hhmm($row->getOriginal($column)) === self::hhmm($row->{$column})) {
                    $row->{$column} = $row->getOriginal($column);
                }
            }
            if ($row->isDirty()) {
                $row->save();
                $changed[] = $name;
            }
        }

        if ($changed !== []) {
            Activity::record('opening_hours.changed', $club, auth()->user(), ['days' => $changed]);
        }
    }

    private static function hhmm(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}

<?php

namespace App\Filament\Resources\Concerns;

use App\Models\Club;
use App\Reports\DayRange;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * A From/Until filter by business day, so "10 Dec" includes what happened
 * at 12:30 AM that night (admin design, 11).
 */
final class BusinessDayFilter
{
    public static function make(string $name, string $column): Filter
    {
        $day = fn (string $date) => DayRange::of(Club::current(), CarbonImmutable::parse($date), CarbonImmutable::parse($date));

        return Filter::make($name)
            ->schema([
                DatePicker::make('from')->label('From'),
                DatePicker::make('until')->label('Until'),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $q, string $from) => $q->where($column, '>=', $day($from)->start))
                ->when($data['until'] ?? null, fn (Builder $q, string $until) => $q->where($column, '<', $day($until)->end)))
            ->indicateUsing(function (array $data): ?string {
                $from = ($data['from'] ?? null) ? CarbonImmutable::parse($data['from'])->format('j M') : null;
                $until = ($data['until'] ?? null) ? CarbonImmutable::parse($data['until'])->format('j M') : null;

                return match (true) {
                    $from && $until => "{$from} to {$until}",
                    (bool) $from => "From {$from}",
                    (bool) $until => "Until {$until}",
                    default => null,
                };
            });
    }
}

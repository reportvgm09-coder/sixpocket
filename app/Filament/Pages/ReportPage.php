<?php

namespace App\Filament\Pages;

use App\Booking\OpeningHours;
use App\Filament\Concerns\OwnerOnly;
use App\Models\Club;
use App\Reports\DayRange;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * A money report over a range of business days, with presets and a CSV
 * download (admin design, 7.1 and 7.2).
 */
abstract class ReportPage extends Page
{
    use OwnerOnly;

    /** The longest range a report adds up, so a typo can't ask for years. */
    public const MAX_DAYS = 366;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /**
     * @return array{0: string, 1: string} Y-m-d
     */
    abstract protected function defaultRange(): array;

    /** The CSV for the current range. */
    abstract protected function csv(DayRange $range): string;

    /** The download's name before the dates: "takings", "gst". */
    abstract protected function csvName(): string;

    public function mount(): void
    {
        $this->tidy();
    }

    public function preset(string $name): void
    {
        $today = $this->today();
        [$this->from, $this->to] = match ($name) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'yesterday' => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => [$today->startOfMonth()->toDateString(), $today->toDateString()],
        };
    }

    public function updatedFrom(): void
    {
        $this->tidy('from');
    }

    public function updatedTo(): void
    {
        $this->tidy('to');
    }

    protected function range(): DayRange
    {
        return DayRange::of(Club::current(), CarbonImmutable::parse($this->from), CarbonImmutable::parse($this->to));
    }

    /** Today's business day, so "Today" at 12:30 AM is still last night. */
    protected function today(): CarbonImmutable
    {
        return OpeningHours::businessDate(Club::current(), now());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function (): StreamedResponse {
                    $csv = $this->csv($this->range());

                    return response()->streamDownload(function () use ($csv) {
                        echo $csv;
                    }, "{$this->csvName()}-{$this->from}-to-{$this->to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    /**
     * Unreadable dates go back to the default range; a range that ends
     * before it starts is closed up to the date just changed, and a range
     * longer than MAX_DAYS is cut from the other end.
     */
    private function tidy(?string $changed = null): void
    {
        [$defaultFrom, $defaultTo] = $this->defaultRange();
        $from = $this->date($this->from) ?? CarbonImmutable::parse($defaultFrom);
        $to = $this->date($this->to) ?? CarbonImmutable::parse($defaultTo);

        if ($to->lessThan($from)) {
            $changed === 'to' ? $to = $from : $from = $to;
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $changed === 'to' ? $from = $to->subDays(self::MAX_DAYS - 1) : $to = $from->addDays(self::MAX_DAYS - 1);
        }

        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        return $date && $date->toDateString() === $value ? $date : null;
    }
}

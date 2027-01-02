<?php

namespace App\Filament\Pages;

use App\Credit\Balance;
use App\Models\Club;
use App\Reports\DayRange;
use App\Reports\TakingsReport;

/**
 * Takings by business day (admin design, 7.1). Default: this month.
 */
class Takings extends ReportPage
{
    protected static ?string $title = 'Takings';

    protected static ?string $slug = 'takings';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.reports.takings';

    protected function defaultRange(): array
    {
        $today = $this->today();

        return [$today->startOfMonth()->toDateString(), $today->toDateString()];
    }

    protected function csv(DayRange $range): string
    {
        return TakingsReport::csv(TakingsReport::for(Club::current(), $range));
    }

    protected function csvName(): string
    {
        return 'takings';
    }

    protected function getViewData(): array
    {
        $owed = Balance::owing(Club::current())->filter(fn (int $paise) => $paise > 0);

        return ['report' => TakingsReport::for(Club::current(), $this->range()), 'owed' => $owed];
    }
}

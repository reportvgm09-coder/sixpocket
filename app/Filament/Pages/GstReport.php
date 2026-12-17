<?php

namespace App\Filament\Pages;

use App\Models\Club;
use App\Reports\DayRange;
use App\Reports\GstReport as Report;

/**
 * The GST report for the accountant (admin design, 7.2). Default: last
 * calendar month.
 */
class GstReport extends ReportPage
{
    protected static ?string $title = 'GST report';

    protected static ?string $slug = 'gst-report';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.reports.gst';

    protected function defaultRange(): array
    {
        $lastMonth = $this->today()->subMonthNoOverflow();

        return [$lastMonth->startOfMonth()->toDateString(), $lastMonth->endOfMonth()->toDateString()];
    }

    protected function csv(DayRange $range): string
    {
        return Report::csv(Report::for(Club::current(), $range));
    }

    protected function csvName(): string
    {
        return 'gst';
    }

    protected function getViewData(): array
    {
        return ['report' => Report::for(Club::current(), $this->range())];
    }
}

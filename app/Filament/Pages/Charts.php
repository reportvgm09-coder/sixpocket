<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\OwnerOnly;
use App\Models\Club;
use App\Reports\Insights;
use Filament\Pages\Page;
use Livewire\Attributes\Renderless;

/**
 * The chart and pivot table over the last days' paid bills.
 */
class Charts extends Page
{
    use OwnerOnly;

    protected static ?string $title = 'Charts';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.charts';

    /**
     * The paid bills' lines for the chart and pivot table; the browser asks.
     */
    #[Renderless]
    public function insights(int $days): array
    {
        return Insights::for(Club::current(), now(), $days);
    }
}

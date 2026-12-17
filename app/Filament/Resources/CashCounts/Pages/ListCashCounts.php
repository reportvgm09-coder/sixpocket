<?php

namespace App\Filament\Resources\CashCounts\Pages;

use App\Filament\Resources\CashCounts\CashCountResource;
use Filament\Resources\Pages\ListRecords;

class ListCashCounts extends ListRecords
{
    protected static string $resource = CashCountResource::class;

    public function getSubheading(): ?string
    {
        return 'Counted at the counter. They can’t be changed here.';
    }
}

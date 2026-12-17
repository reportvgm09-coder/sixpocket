<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\OwnerOnly;
use Filament\Pages\Dashboard;

/**
 * The owner's first page: today at the club.
 */
class Home extends Dashboard
{
    use OwnerOnly;

    protected static ?string $title = 'Today';

    protected static ?string $navigationLabel = 'Home';

    protected static string|\UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 1;
}

<?php

namespace App\Filament\Pages;

use App\Booking\OpeningHours;
use App\Filament\Concerns\OwnerOnly;
use App\Models\Club;
use App\Reports\TodaySummary;
use Filament\Pages\Dashboard;

/**
 * The owner's first page: today at the club (admin design, 6). Refreshes
 * every 30 seconds.
 */
class Home extends Dashboard
{
    use OwnerOnly;

    protected static ?string $title = 'Today';

    protected static ?string $navigationLabel = 'Home';

    protected static string|\UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.home';

    public function getHeading(): string
    {
        return 'Today · '.OpeningHours::businessDate(Club::current(), now())->format('D j M');
    }

    public function getSubheading(): ?string
    {
        $pc = $this->summary()['pc'];
        if (! $pc) {
            return null;
        }

        return 'Club PC: '.($pc['online'] ? 'online' : 'not in touch').' · '.($pc['last_sent'] ? 'last sent '.$pc['last_sent'] : 'nothing sent yet');
    }

    protected function getViewData(): array
    {
        return ['today' => $this->summary()];
    }

    private ?array $summary = null;

    private function summary(): array
    {
        return $this->summary ??= TodaySummary::for(Club::current(), now());
    }
}

<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Billing\BillSummary;
use App\Filament\Resources\Bills\BillResource;
use App\Models\Bill;
use Filament\Resources\Pages\ViewRecord;

/**
 * One bill, read only: lines, tax, payments, who opened, closed or
 * cancelled it, and the customer's invoice page.
 */
class ViewBill extends ViewRecord
{
    protected static string $resource = BillResource::class;

    protected string $view = 'filament.bills.view';

    public function getTitle(): string
    {
        return $this->getRecord()->invoice_number ?? 'Open bill';
    }

    protected function getViewData(): array
    {
        /** @var Bill $bill */
        $bill = $this->getRecord()->load(['payments.user', 'sessions.station', 'opener', 'closer', 'canceller']);

        return ['bill' => $bill, 'summary' => BillSummary::for($bill), 'what' => BillResource::what($bill)];
    }
}

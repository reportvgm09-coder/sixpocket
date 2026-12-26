<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Message;
use Filament\Resources\Pages\ViewRecord;

/**
 * One booking: details, customer and its history from the activity log.
 */
class ViewBooking extends ViewRecord
{
    protected static string $resource = BookingResource::class;

    protected string $view = 'filament.bookings.view';

    public function getTitle(): string
    {
        return 'Booking '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return [BookingResource::cancelAction()->record($this->getRecord())];
    }

    protected function getViewData(): array
    {
        /** @var Booking $booking */
        $booking = $this->getRecord()->load(['customer', 'station']);

        return [
            'booking' => $booking,
            'messages' => $booking->messages()->where('status', '!=', Message::SKIPPED)->orderBy('sent_at')->orderBy('id')->get(),
            'history' => Activity::where('subject_type', $booking->getMorphClass())->where('subject_id', $booking->getKey())
                ->with('user')->orderBy('created_at')->orderBy('id')->get(),
        ];
    }
}

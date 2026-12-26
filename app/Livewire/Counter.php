<?php

namespace App\Livewire;

use App\Billing\BillSummary;
use App\Billing\Discount;
use App\Booking\Availability;
use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\BookingRules;
use App\Booking\CancelBooking;
use App\Booking\CreateBooking;
use App\Booking\OpeningHours;
use App\Counter\AddMenuItem;
use App\Counter\ApplyDiscount;
use App\Counter\BlockStation;
use App\Counter\BookingClash;
use App\Counter\CancelPaidBill;
use App\Counter\CashDrawer;
use App\Counter\CheckInBooking;
use App\Counter\CountCash;
use App\Counter\CounterBoard;
use App\Counter\CounterException;
use App\Counter\DiscardBill;
use App\Counter\MarkNoShow;
use App\Counter\MoveBooking;
use App\Counter\MoveSession;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\PayOutCash;
use App\Counter\RemoveOneItem;
use App\Counter\SetBillCustomer;
use App\Counter\SetExpectedEnd;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Counter\SwitchPlayers;
use App\Counter\UnblockStation;
use App\Counter\UndoPayOut;
use App\Credit\Balance;
use App\Credit\CreditRefused;
use App\Credit\Customers;
use App\Credit\TakeRepayment;
use App\Credit\UndoRepayment;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Hub\HubState;
use App\Hub\HubStatus;
use App\Hub\OfflineLimits;
use App\Hub\PhoneBookings;
use App\Livewire\Concerns\ManagesLights;
use App\Members\MakeMember;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\Club;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\KitchenSlip;
use App\Models\Membership;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use App\Printing\Kitchen;
use App\Printing\Printers;
use App\Printing\PrinterSettings;
use App\Printing\PrintSlip;
use App\Printing\ReceiptPage;
use App\Printing\SendToKitchen;
use App\Support\IndianMobile;
use App\Support\Mode;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * The counter screen: every station at a glance, today's bookings, and the
 * sheets staff use to check in, start, stop, bill and block. The board
 * re-reads every 5 seconds.
 */
#[Layout('components.layouts.staff')]
#[Title('Counter')]
class Counter extends Component
{
    use ManagesLights;

    /** Which sheet is open: start, manage, bill, block, bills, bookings, booking or phone. */
    #[Locked]
    public ?string $sheet = null;

    /** The one-line note going out with the next kitchen slip. */
    public string $kitchenNote = '';

    /** The return to the internet this counter has already announced. */
    #[Locked]
    public ?string $backOnlineSeen = null;

    #[Locked]
    public ?int $stationId = null;

    #[Locked]
    public ?string $billId = null;

    #[Locked]
    public ?string $bookingId = null;

    // Start sheet
    public string $customerName = '';

    public string $mode = 'single';

    /** Minutes from now the group expects to play; empty means open. */
    public int|string $expectedMinutes = '';

    /**
     * The booking a walk-in would run into, found on Start.
     *
     * @var array{booking_id: int, alternative_id: ?int, message: string}|null
     */
    #[Locked]
    public ?array $clash = null;

    // Block sheet
    public string $blockReason = '';

    public int|string $blockMinutes = '';

    // Booking sheet
    public string $cancelReason = '';

    // Phone booking sheet
    public string $phoneGame = 'snooker';

    /** A station id, or "any". */
    public string $phoneStation = 'any';

    public string $phoneMode = 'single';

    public string $phoneDate = '';

    /** "Y-m-d H:i", from the times shown. */
    public string $phoneTime = '';

    public int|string $phoneMinutes = 60;

    public string $phoneName = '';

    public string $phoneNumber = '';

    public bool $phoneWhatsapp = true;

    #[Locked]
    public string $phoneToken = '';

    // Bill sheet
    public string $discountType = 'amount';

    public string $discountValue = '';

    public string $discountReason = '';

    /** @var array{cash: string, upi: string, card: string, credit: string} rupees, as typed */
    public array $split = ['cash' => '', 'upi' => '', 'card' => '', 'credit' => ''];

    /**
     * A credit payment just refused, for the owner to allow.
     *
     * @var array{bill_id: string, payments: array<string, int>, message: string}|null
     */
    #[Locked]
    public ?array $creditRefusal = null;

    public string $buyerGstin = '';

    public string $buyerName = '';

    public string $cancelBillReason = '';

    /** The cash sheet's open form: null, 'payout' or 'count'. */
    public ?string $cashStep = null;

    public string $payOutRupees = '';

    public int|string $payOutCategory = '';

    public string $payOutNote = '';

    public string $countedRupees = '';

    public string $leftRupees = '';

    public string $countNote = '';

    /** The mobile number typed on the start or bill sheet. */
    public string $customerPhone = '';

    #[Locked]
    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $memberName = '';

    public string $repayRupees = '';

    /** Becomes the next repayment's id, so a request sent twice records once. */
    #[Locked]
    public string $repayToken = '';

    public function boot(): void
    {
        abort_unless($this->user()->active && $this->user()->roleIn($this->club()), 403);
    }

    // ---------- sheets ----------

    public function openStart(int $stationId): void
    {
        $this->open('start', station: $this->station($stationId));
        $this->reset('customerName', 'customerPhone', 'mode', 'expectedMinutes');
    }

    public function openManage(int $stationId): void
    {
        $this->open('manage', station: $this->station($stationId));
    }

    public function openBlock(int $stationId): void
    {
        $this->open('block', station: $this->station($stationId));
        $this->reset('blockReason', 'blockMinutes');
    }

    public function openBill(string $billId): void
    {
        $this->open('bill', bill: $this->bill($billId));
        $this->reset('discountType', 'discountValue', 'discountReason', 'split', 'buyerGstin', 'buyerName', 'cancelBillReason', 'customerPhone');
    }

    public function openBills(): void
    {
        $this->open('bills');
    }

    public function openBookings(): void
    {
        $this->open('bookings');
    }

    /**
     * Book for a caller, from the bookings list or from a free card (which
     * picks its game and station).
     */
    public function openPhone(?int $stationId = null): void
    {
        $station = $stationId ? $this->station($stationId) : null;
        $this->open('phone');
        $this->reset('phoneMode', 'phoneTime', 'phoneMinutes', 'phoneName', 'phoneNumber', 'phoneWhatsapp');
        $this->phoneGame = $station?->game->value ?? Game::Snooker->value;
        $this->phoneStation = $station ? (string) $station->id : 'any';
        $this->phoneDate = OpeningHours::businessDate($this->club(), now())->toDateString();
        $this->phoneToken = (string) Str::uuid();
    }

    public function updatedPhoneGame(): void
    {
        $this->phoneStation = 'any';
        $this->phoneTime = '';
    }

    public function updatedPhoneStation(): void
    {
        $this->phoneTime = '';
    }

    public function updatedPhoneDate(): void
    {
        $this->phoneTime = '';
    }

    public function openBooking(string $bookingId): void
    {
        $this->open('booking', booking: $this->booking($bookingId));
        $this->reset('cancelReason');
    }

    public function openCash(): void
    {
        $this->open('cash');
        $this->reset('cashStep', 'payOutRupees', 'payOutCategory', 'payOutNote', 'countedRupees', 'leftRupees', 'countNote');
    }

    public function printBill(): void
    {
        $bill = $this->bill($this->billId);
        if (! Mode::isHub() || $bill->isOpen()) {
            return;
        }
        $printer = app(PrinterSettings::class)->bill();
        if (! $printer) {
            $this->toast('Choose a bill printer first.', 'error');

            return;
        }

        app(Printers::class)->print($printer, app(ReceiptPage::class)->html($bill))
            ? $this->toast("Bill sent to {$printer}.")
            : $this->toast("The bill didn't print. Check the printer, then tap Print again.", 'error');
    }

    public function sendToKitchen(): void
    {
        if (! Mode::isHub()) {
            return;
        }
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill) {
            $slip = app(SendToKitchen::class)->handle($bill, $this->kitchenNote, $this->user());
            $this->kitchenNote = '';
            $slip->printed_at
                ? $this->toast("Kitchen slip {$slip->number} sent.")
                : $this->toast("Kitchen slip {$slip->number} didn't print", 'error');
        });
    }

    public function reprintSlip(): void
    {
        $slip = Mode::isHub() ? $this->lastSlip($this->bill($this->billId)) : null;
        if (! $slip) {
            return;
        }

        app(PrintSlip::class)->handle($slip, copy: (bool) $slip->printed_at)
            ? $this->toast("Kitchen slip {$slip->number} printed again.")
            : $this->toast("Kitchen slip {$slip->number} didn't print", 'error');
    }

    public function retrySlip(string $id): void
    {
        $slip = $this->slip($id);

        app(PrintSlip::class)->handle($slip)
            ? $this->toast("Kitchen slip {$slip->number} sent.")
            : $this->toast("Kitchen slip {$slip->number} didn't print", 'error');
    }

    public function dismissSlip(string $id): void
    {
        $this->slip($id)->update(['dismissed_at' => now()]);
    }

    public function openPrinters(): void
    {
        // Printing is the desktop app's: the website has no printers.
        if (Mode::isHub()) {
            $this->open('printers');
        }
    }

    public function choosePrinter(string $which, string $name): void
    {
        if (! Mode::isHub() || ! in_array($which, PrinterSettings::WHICH, true)) {
            return;
        }
        if ($name !== '' && ! in_array($name, array_column(app(Printers::class)->all(), 'name'), true)) {
            return;
        }

        app(PrinterSettings::class)->set($which, $name ?: null);
    }

    public function testPrint(string $which): void
    {
        if (! Mode::isHub() || ! in_array($which, PrinterSettings::WHICH, true)) {
            return;
        }
        $printer = app(PrinterSettings::class)->{$which}();
        if (! $printer) {
            $this->toast("Choose a {$which} printer first.", 'error');

            return;
        }

        $page = view('print.test', ['for' => $which === 'bill' ? 'Bills' : 'Kitchen slips'])->render();
        app(Printers::class)->print($printer, $page)
            ? $this->toast("Test page sent to {$printer}.")
            : $this->toast("The test page didn't print.", 'error');
    }

    /**
     * @return array{printers: list<array{name: string, label: string}>, chosen: array<string, ?string>}
     */
    private function printerData(): array
    {
        $settings = app(PrinterSettings::class);

        return [
            'printers' => app(Printers::class)->all(),
            'chosen' => ['bill' => $settings->bill(), 'kitchen' => $settings->kitchen()],
        ];
    }

    public function openCustomers(): void
    {
        $this->open('customers');
        $this->reset('customerSearch');
    }

    public function openCustomer(int $id): void
    {
        $customer = Customer::findOrFail($id);
        $this->open('customer');
        $this->customerId = $customer->id;
        $this->reset('memberName');
        $this->reset('repayRupees');
        $this->repayToken = strtolower((string) Str::ulid());
    }

    public function closeSheet(): void
    {
        $this->open(null);
    }

    // ---------- bookings ----------

    /**
     * One tap on a booked card. A no-show is checked in only with
     * $confirm, which the button asks for first.
     */
    public function checkIn(string $bookingId, bool $confirm = false): void
    {
        $booking = $this->booking($bookingId);

        $this->attempt(function () use ($booking, $confirm) {
            $session = app(CheckInBooking::class)->handle($booking, $this->user(), now(), $confirm);
            $this->closeSheet();
            $this->toast("{$booking->station->name} started · ".($session->customer_name ?? $booking->code).' checked in.');
        });
    }

    public function noShow(string $bookingId): void
    {
        $booking = $this->booking($bookingId);

        $this->attempt(function () use ($booking) {
            app(MarkNoShow::class)->handle($booking, $this->user());
            $this->toast("{$booking->code} marked as a no-show.");
        });
    }

    public function moveBooking(int $toStationId): void
    {
        $booking = $this->booking($this->bookingId);
        $to = $this->station($toStationId);

        $this->attempt(function () use ($booking, $to) {
            app(MoveBooking::class)->handle($booking, $to, $this->user(), now());
            $this->toast("Moved {$booking->code} to {$to->name}.");
        });
    }

    public function savePhoneBooking(): void
    {
        $this->attempt(function () {
            $game = Game::tryFrom($this->phoneGame) ?? throw new CounterException('Pick a game.');
            if ($this->phoneTime === '') {
                throw new CounterException('Pick a start time.');
            }
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->phoneDate, config('app.timezone'));
                $at = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->phoneTime, config('app.timezone'));
            } catch (Throwable) {
                throw new CounterException('Pick the day and time again.');
            }

            try {
                $request = new BookingRequest(
                    game: $game,
                    stationId: ctype_digit($this->phoneStation) ? (int) $this->phoneStation : null,
                    mode: $game === Game::Ps5 ? PlayerMode::tryFrom($this->phoneMode) : null,
                    date: $date,
                    startsAt: $at,
                    minutes: (int) $this->phoneMinutes,
                    name: $this->phoneName,
                    phone: $this->phoneNumber,
                    source: Booking::PHONE,
                    by: $this->user(),
                    requestToken: $this->phoneToken,
                    whatsapp: $this->phoneWhatsapp,
                );
                // On the club PC the website decides while it can be reached.
                $booking = Mode::isHub()
                    ? app(PhoneBookings::class)->create($this->club(), $request, now())
                    : app(CreateBooking::class)->handle($this->club(), $request, now());
            } catch (BookingException $e) {
                // The booking rules speak to customers; say it to staff.
                throw new CounterException(match ($e->field) {
                    'name' => "Enter the caller's name (2 to 40 letters).",
                    'phone' => "Enter the caller's 10-digit mobile number.",
                    default => $e->reason === 'taken' ? 'That time has just gone. Pick another.' : $e->getMessage(),
                });
            }

            $this->open('booking', booking: $booking);
            $this->toast("Booked {$booking->code} for {$booking->customerName()}.");
        });
    }

    public function cancelBooking(): void
    {
        $booking = $this->booking($this->bookingId);

        $this->attempt(function () use ($booking) {
            if (blank($this->cancelReason)) {
                throw new CounterException('Say why the booking is cancelled.');
            }
            app(CancelBooking::class)->handle($booking, now(), $this->user(), $this->cancelReason);
            $this->open('bookings');
            $this->toast("Booking {$booking->code} cancelled.");
        });
    }

    // ---------- sessions ----------

    /**
     * Starts the walk-in, or (when it would run into a booking) keeps the
     * sheet open with the clash and the three ways out of it.
     */
    public function start(bool $allowClash = false): void
    {
        $this->startWalkIn($allowClash);
    }

    public function startUntilClash(): void
    {
        $this->startWalkIn(false, $this->clashBooking()->starts_at);
    }

    public function moveClashAndStart(): void
    {
        $booking = $this->clashBooking();
        $to = $this->station($this->clash['alternative_id']);

        $this->attempt(function () use ($booking, $to) {
            app(MoveBooking::class)->handle($booking, $to, $this->user(), now());
            $this->toast("Moved {$booking->code} to {$to->name}.");
            $this->startWalkIn();
        });
    }

    private function startWalkIn(bool $allowClash = false, ?CarbonInterface $until = null): void
    {
        $station = $this->station($this->stationId);

        $this->attempt(function () use ($station, $allowClash, $until) {
            try {
                app(StartSession::class)->handle(
                    $station,
                    $this->user(),
                    $this->customerName,
                    $until ?? $this->minutesFromNow($this->expectedMinutes),
                    $station->game === Game::Ps5 ? PlayerMode::tryFrom($this->mode) : null,
                    $allowClash,
                    $this->customerPhone,
                );
            } catch (BookingClash $clash) {
                $this->clash = ['booking_id' => $clash->booking->id, 'alternative_id' => $clash->alternative?->id, 'message' => $clash->getMessage()];

                return;
            }
            $this->closeSheet();
            $this->toast("{$station->name} started.");
        });
    }

    public function stop(string $sessionId): void
    {
        $session = $this->session($sessionId);

        $this->attempt(function () use ($session) {
            $bill = app(StopSession::class)->handle($session, $this->user());
            $this->openBill($bill->id);
            $this->toast("{$session->station->name} stopped.");
        });
    }

    public function switchPlayers(string $sessionId, string $mode): void
    {
        $session = $this->session($sessionId);

        $this->attempt(function () use ($session, $mode) {
            $mode = PlayerMode::from($mode);
            app(SwitchPlayers::class)->handle($session, $mode, $this->user());
            $this->toast("{$session->station->name} is on {$mode->label()} now.");
        });
    }

    public function move(string $sessionId, int $toStationId): void
    {
        $session = $this->session($sessionId);
        $to = $this->station($toStationId);

        $this->attempt(function () use ($session, $to) {
            app(MoveSession::class)->handle($session, $to, $this->user());
            $this->open('manage', station: $to);
            $this->toast("Moved to {$to->name}.");
        });
    }

    public function setEnd(string $sessionId, ?int $minutes = null): void
    {
        $session = $this->session($sessionId);

        $this->attempt(function () use ($session, $minutes) {
            $until = $this->minutesFromNow($minutes);
            app(SetExpectedEnd::class)->handle($session, $until, $this->user());
            $this->toast($until ? 'Playing till '.$until->format('g:i A').'.' : 'Open-ended.');
        });
    }

    // ---------- blocks ----------

    public function block(): void
    {
        $station = $this->station($this->stationId);

        $this->attempt(function () use ($station) {
            $until = $this->minutesFromNow($this->blockMinutes);
            $clamped = false;
            if ($this->offline(now())) {
                ['until' => $until, 'clamped' => $clamped] = OfflineLimits::blockUntil($this->club(), $until, now());
            }

            app(BlockStation::class)->handle($station, $this->user(), $this->blockReason, $until);
            $this->closeSheet();
            $this->toast($clamped
                ? 'Blocked until closing ('.$until->format('g:i A').'). Longer blocks need the internet.'
                : "{$station->name} blocked.");
        });
    }

    public function unblock(int $stationId): void
    {
        $station = $this->station($stationId);

        $this->attempt(function () use ($station) {
            app(UnblockStation::class)->handle($station, $this->user());
            $this->toast("{$station->name} is free.");
        });
    }

    // ---------- bills ----------

    public function openCafeBill(): void
    {
        $bill = app(OpenCafeBill::class)->handle($this->club(), $this->user());
        $this->openBill($bill->id);
    }

    public function addItem(int $menuItemId): void
    {
        $item = MenuItem::where('club_id', $this->club()->id)->findOrFail($menuItemId);
        $bill = $this->bill($this->billId);

        $this->attempt(fn () => app(AddMenuItem::class)->handle($bill, $item, $this->user()));
    }

    public function removeItem(string $lineId): void
    {
        $line = BillLine::whereKey($lineId)->whereHas('bill', fn ($q) => $q->where('club_id', $this->club()->id))->firstOrFail();

        $this->attempt(fn () => app(RemoveOneItem::class)->handle($line, $this->user()));
    }

    public function discount(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill) {
            $value = trim($this->discountValue);
            $discount = match (true) {
                $this->discountType === 'percent' && ctype_digit($value) && (int) $value >= 1 && (int) $value <= 100 => Discount::percent((int) $value),
                $this->discountType === 'amount' && ($paise = self::paise($value)) > 0 => Discount::amount($paise),
                default => throw new CounterException($this->discountType === 'percent'
                    ? 'Enter a percentage from 1 to 100.'
                    : 'Enter the discount in rupees.'),
            };

            app(ApplyDiscount::class)->handle($bill, $discount, $this->discountReason, $this->user());
            $this->reset('discountValue', 'discountReason');
            $this->toast('Discount added.');
        });
    }

    public function clearDiscount(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(fn () => app(ApplyDiscount::class)->handle($bill, null, null, $this->user()));
    }

    /**
     * Pays the whole bill one way, or (with no method) as typed in the split
     * fields. A one-tap payment carries the total the staff member saw, so a
     * bill changed from another device in the meantime is refused, not
     * recorded as paid at the new amount.
     */
    public function pay(?string $method = null, int $shownTotal = 0): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill, $method, $shownTotal) {
            if ($method !== null) {
                $payments = [$method => $shownTotal];
            } else {
                $payments = [];
                foreach ($this->split as $way => $rupees) {
                    if (trim((string) $rupees) === '') {
                        continue;
                    }
                    $paise = self::paise((string) $rupees);
                    if ($paise < 0) {
                        throw new CounterException('Enter amounts in rupees, like 250 or 99.50.');
                    }
                    $payments[$way] = $paise;
                }
            }

            $this->takePaymentFor($bill, $payments);
        });
    }

    public function saveCustomer(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill) {
            if (trim($this->customerPhone) === '') {
                throw new CounterException('Enter a 10-digit mobile number.');
            }
            app(SetBillCustomer::class)->handle($bill, $this->customerPhone, null, $this->user());
            $this->reset('customerPhone');
        });
    }

    public function removeCustomer(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(fn () => app(SetBillCustomer::class)->handle($bill, '', null, $this->user()));
    }

    /**
     * The owner pays a refused bill on credit all the same.
     */
    public function payAnyway(): void
    {
        $refused = $this->creditRefusal;
        if (! $refused || $refused['bill_id'] !== $this->billId) {
            return;
        }
        $bill = $this->bill($this->billId);

        $this->attempt(fn () => $this->takePaymentFor($bill, $refused['payments'], override: true));
    }

    /**
     * @param  array<string, int>  $payments
     */
    private function takePaymentFor(Bill $bill, array $payments, bool $override = false): void
    {
        $this->creditRefusal = null;
        try {
            $paid = app(PayBill::class)->handle($bill, $payments, $this->user(), $this->buyerGstin, $this->buyerName, $override);
        } catch (CreditRefused $refused) {
            if (Gate::allows('use-owner-pages')) {
                $this->creditRefusal = ['bill_id' => $bill->id, 'payments' => $payments, 'message' => $refused->getMessage()];
            }

            throw $refused;
        }
        $this->toast("Paid · {$paid->invoice_number}");
    }

    public function discardBill(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill) {
            app(DiscardBill::class)->handle($bill, $this->user());
            $this->closeSheet();
            $this->toast('Bill discarded.');
        });
    }

    /**
     * The owner's login only (admin design, 8.3).
     */
    public function cancelPaidBill(): void
    {
        $bill = $this->bill($this->billId);

        $this->attempt(function () use ($bill) {
            app(CancelPaidBill::class)->handle($bill, $this->cancelBillReason, $this->user());
            $this->reset('cancelBillReason');
            $this->toast('Bill cancelled. If you gave money back, record it with Pay out cash.');
        });
    }

    // ---------- customers ----------

    public function makeMember(): void
    {
        $customer = Customer::findOrFail($this->customerId);

        $this->attempt(function () use ($customer) {
            app(MakeMember::class)->handle($this->club(), $customer, $this->user(), $this->memberName);
            $this->reset('memberName');
            $this->toast($customer->fresh()->name.' is a member now.');
        });
    }

    public function takePayment(string $method): void
    {
        $customer = Customer::findOrFail($this->customerId);

        $this->attempt(function () use ($customer, $method) {
            $entry = app(TakeRepayment::class)->handle(
                $this->club(), $customer, max(0, self::paise($this->repayRupees)), $method, $this->user(), token: $this->repayToken,
            );
            $this->reset('repayRupees');
            $this->repayToken = strtolower((string) Str::ulid());
            $this->toast('Taken '.self::money(-$entry->amount_paise).' from '.$customer->displayName().'.');
        });
    }

    public function undoRepayment(string $id): void
    {
        $entry = CreditEntry::where('club_id', $this->club()->id)->findOrFail($id);

        $this->attempt(function () use ($entry) {
            app(UndoRepayment::class)->handle($entry, $this->user(), now());
            $this->toast('Payment undone.');
        });
    }

    // ---------- cash ----------

    public function payOut(): void
    {
        $this->attempt(function () {
            $paise = self::paise($this->payOutRupees);
            $paidOut = app(PayOutCash::class)->handle($this->club(), max(0, $paise), (int) $this->payOutCategory, $this->payOutNote, $this->user());
            $this->reset('cashStep', 'payOutRupees', 'payOutCategory', 'payOutNote');
            $this->toast('Paid out '.self::money($paidOut->amount_paise).' · '.$paidOut->note.'.');
        });
    }

    public function undoPayOut(string $id): void
    {
        $paidOut = Expense::where('club_id', $this->club()->id)->where('source', Expense::COUNTER)->findOrFail($id);

        $this->attempt(function () use ($paidOut) {
            app(UndoPayOut::class)->handle($paidOut, $this->user(), now());
            $this->toast('Paid-out undone.');
        });
    }

    public function countCash(): void
    {
        $this->attempt(function () {
            $counted = self::paise($this->countedRupees);
            $left = self::paise($this->leftRupees);
            if ($counted < 0 || $left < 0) {
                throw new CounterException('Enter the cash counted and left in rupees, like 2225 or 2000.');
            }

            $count = app(CountCash::class)->handle($this->club(), $counted, $left, $this->countNote, $this->user(), now());
            $difference = $count->differencePaise();
            $this->reset('cashStep', 'countedRupees', 'leftRupees', 'countNote');
            $this->toast('Counted '.self::money($count->counted_paise).'. '.match (true) {
                $difference < 0 => self::money(-$difference).' short.',
                $difference > 0 => self::money($difference).' over.',
                default => 'Matches.',
            });
        });
    }

    // ---------- view ----------

    public function render(): View
    {
        if ($this->runsOnPc()) {
            return view('livewire.counter-on-pc', ['club' => $this->club()]);
        }

        $now = now();
        $board = CounterBoard::for($this->club(), $now);
        $hub = HubStatus::forCounter($now);

        // "Back online" is said once per return, not on every refresh.
        if ($hub !== null && $hub['back_online'] !== null && $hub['back_online_at'] !== $this->backOnlineSeen) {
            $this->backOnlineSeen = $hub['back_online_at'];
            $this->toast($hub['back_online']);
        }

        return view('livewire.counter', [
            'board' => $board,
            'now' => $now,
            'hub' => $hub,
            'failedSlips' => $hub === null ? collect() : KitchenSlip::where('club_id', $this->club()->id)
                ->whereNull('printed_at')->whereNull('dismissed_at')->orderBy('created_at')->get(),
            'owner' => Gate::allows('use-owner-pages'),
            'lights' => $this->lights($now),
            'waiting' => count(array_filter($board['open_bills'], fn ($b) => ! $b['running'])),
        ] + $this->sheetData($board, $now));
    }

    /**
     * @return array<string, mixed>
     */
    private function sheetData(array $board, $now): array
    {
        return match ($this->sheet) {
            'block' => ['station' => $this->station($this->stationId)],
            'booking' => $this->bookingData(),
            'phone' => $this->phoneData($now),
            'start' => ['station' => $this->station($this->stationId), 'found' => $this->found()] + $this->clashData(),
            'manage' => $this->manageData($board),
            'bill' => $this->billData($now),
            'cash' => $this->cashData($now),
            'printers' => $this->printerData(),
            'lights' => $this->lightsData(),
            'customers' => ['people' => $this->people()],
            'customer' => $this->customerData($now),
            'bills' => ['paidToday' => Gate::allows('use-owner-pages') ? $this->paidToday($now) : collect()],
            default => [],
        };
    }

    private function manageData(array $board): array
    {
        $station = $this->station($this->stationId);
        $session = $station->openSession()?->load('segments');
        if (! $session) {
            $this->sheet = null;

            return [];
        }

        return [
            'station' => $station,
            'session' => $session,
            'mode' => $session->segments->last()?->mode,
            'freeStations' => array_values(array_filter($board['stations'], fn ($s) => $s['state'] === 'free')),
        ];
    }

    private function bookingData(): array
    {
        $booking = Booking::where('club_id', $this->club()->id)->find($this->bookingId);
        if (! $booking) {
            $this->sheet = null;

            return [];
        }

        $moveTo = $booking->status !== Booking::BOOKED ? collect() : $this->club()->stations()
            ->where('game', $booking->station->game)->whereKeyNot($booking->station_id)->where('active', true)->orderBy('number')->get()
            ->filter(fn (Station $s) => Availability::freeStation($this->club(), $s->game, $s, $booking->starts_at, $booking->ends_at, now(), $booking->id));

        return ['booking' => $booking, 'row' => CounterBoard::bookingRow($booking), 'moveTo' => $moveTo];
    }

    private function clashData(): array
    {
        if (! $this->clash) {
            return ['clashBooking' => null];
        }

        return [
            'clashBooking' => Booking::with('customer')->find($this->clash['booking_id']),
            'clashAlternative' => $this->clash['alternative_id'] ? Station::find($this->clash['alternative_id']) : null,
        ];
    }

    /**
     * The phone sheet's choices: the stations of the game, the free start
     * times on the day, and the lengths that fit the chosen time.
     */
    private function phoneData($now): array
    {
        $game = Game::tryFrom($this->phoneGame) ?? Game::Snooker;
        $stations = $this->club()->stations()->where('game', $game)->where('active', true)->orderBy('number')->get();
        $station = ctype_digit($this->phoneStation) ? $stations->firstWhere('id', (int) $this->phoneStation) : null;
        $dates = OpeningHours::bookableDates($this->club(), $now, BookingRules::for($this->club())->staffWindowDays);
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->phoneDate, config('app.timezone'));
        } catch (Throwable) {
            $date = $dates[0];
        }

        $times = Availability::startTimes($this->club(), $game, $station, $date, $now);
        $chosen = collect($times)->first(fn (array $t) => $t['at']->format('Y-m-d H:i') === $this->phoneTime);
        $mode = $game === Game::Ps5 ? (PlayerMode::tryFrom($this->phoneMode) ?? PlayerMode::Single) : null;

        return [
            'game' => $game,
            'stations' => $stations,
            'station' => $station,
            'dates' => $dates,
            'times' => $times,
            'chosen' => $chosen,
            'durations' => $chosen ? Availability::durationsFor($chosen['max_minutes']) : [],
            'rate' => $stations->first()?->rateFor($mode),
            'offline' => $this->offline($now),
        ];
    }

    /**
     * Bills paid (or since cancelled) on this business day, newest first, so
     * the owner can open one and cancel it.
     *
     * @return Collection<int, Bill>
     */
    private function paidToday($now)
    {
        $today = OpeningHours::businessDate($this->club(), $now)->toDateString();

        return Bill::where('club_id', $this->club()->id)->whereIn('status', [Bill::PAID, Bill::CANCELLED])
            ->where('paid_at', '>=', $now->copy()->subHours(36))->orderByDesc('paid_at')->get()
            ->filter(fn (Bill $bill) => OpeningHours::businessDate($this->club(), $bill->paid_at)->toDateString() === $today)
            ->values();
    }

    private function cashData($now): array
    {
        $drawer = CashDrawer::now($this->club(), $now);
        $lastCount = $drawer['since'];

        return [
            'drawer' => $drawer,
            'sinceText' => match (true) {
                $lastCount === null => 'Since the first sale',
                $lastCount->gt($now->copy()->subHours(12)) => 'Since the '.$lastCount->format('g:i A').' count',
                default => 'Since the count on '.$lastCount->format('j M, g:i A'),
            },
            'undoable' => fn (Expense $paidOut) => $paidOut->recorded_by === $this->user()->id
                && $paidOut->created_at->gte($now->copy()->subMinutes(UndoPayOut::MINUTES)),
            'categories' => ExpenseCategory::where('club_id', $this->club()->id)->where('hidden', false)->orderBy('sort')->orderBy('name')->get(),
        ];
    }

    private function billData($now): array
    {
        $bill = Bill::with('payments', 'sessions.station')->where('club_id', $this->club()->id)->find($this->billId);
        if (! $bill) {
            $this->sheet = null;

            return [];
        }

        return [
            'bill' => $bill,
            'kitchen' => $this->kitchenData($bill),
            'customerLine' => $bill->customer ? app(Customers::class)->summary($this->club(), $bill->customer) : null,
            'label' => CounterBoard::label($bill),
            'summary' => BillSummary::for($bill, $now),
            'runningSession' => $bill->sessions->firstWhere('ended_at', null),
            'menu' => $bill->isOpen()
                ? MenuCategory::where('club_id', $this->club()->id)->orderBy('sort')
                    ->with(['items' => fn ($q) => $q->where('available', true)->orderBy('sort')->orderBy('name')])
                    ->get()->filter(fn ($c) => $c->items->isNotEmpty())
                : collect(),
        ];
    }

    // ---------- helpers ----------

    /**
     * The customers sheet: with no search, those who owe (most first) and then
     * the latest; with one, matches by name or part of a number.
     *
     * @return list<array{id: int, name: string, phone: string, balance: int}>
     */
    private function people(): array
    {
        $owing = Balance::owing($this->club());
        $search = trim($this->customerSearch);
        $digits = preg_match('/^[\d\s+\-()]+$/', $search) ? ltrim((string) preg_replace('/\D/', '', $search), '0') : '';

        $query = Customer::query()->where(fn ($q) => $q->whereNotNull('phone')->orWhereIn('id', $owing->keys()));
        if ($digits !== '') {
            $people = $query->where('phone', 'like', "%{$digits}%")->orderByDesc('updated_at')->limit(30)->get();
        } elseif ($search !== '') {
            $people = $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orderByDesc('updated_at')->limit(30)->get();
        } else {
            $owes = $owing->filter(fn (int $paise) => $paise > 0)->sortDesc()->keys();
            $first = Customer::whereIn('id', $owes)->get()->sortBy(fn (Customer $c) => $owes->search($c->id));
            $people = $first->concat($query->whereNotIn('id', $owes)->orderByDesc('updated_at')->limit(30)->get())->take(30);
        }

        return $people->loadMissing('memberships')->map(fn (Customer $c) => [
            'id' => $c->id,
            'name' => $c->displayName(),
            'phone' => $c->phone ? IndianMobile::display($c->phone) : '',
            'balance' => $owing->get($c->id, 0),
            'member' => $c->isMember($this->club()->id),
        ])->values()->all();
    }

    private function customerData($now): array
    {
        $customer = Customer::find($this->customerId);
        if (! $customer) {
            $this->sheet = null;

            return [];
        }
        $club = $this->club();
        $paid = Bill::where('club_id', $club->id)->where('customer_id', $customer->id)->where('status', Bill::PAID);
        $last = (clone $paid)->max('paid_at');
        $account = CreditAccount::where('club_id', $club->id)->where('customer_id', $customer->id)->first();

        return [
            'customer' => $customer,
            'membership' => Membership::current($club, $customer),
            'visits' => (clone $paid)->count(),
            'visitWindow' => Mode::isHub() ? ' in '.config('sixpocket.hub.keep_days').' days' : '',
            'lastVisit' => $last ? CarbonImmutable::parse($last) : null,
            'spent' => (int) (clone $paid)->sum('total_paise'),
            'balance' => Balance::of($club, $customer),
            'limit' => $account?->active ? $account->limit_paise : null,
            'entries' => CreditEntry::where('club_id', $club->id)->where('customer_id', $customer->id)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get(),
            'undoableEntry' => fn (CreditEntry $entry) => UndoRepayment::offered($entry, $this->user(), $now),
        ];
    }

    /**
     * Who the number typed so far belongs to.
     *
     * @return array{name: string, line: string}|null null until it's a whole number
     */
    private function found(): ?array
    {
        $phone = IndianMobile::normalize($this->customerPhone);
        if ($phone === null) {
            return null;
        }
        $customer = Customer::where('phone', $phone)->first();

        return $customer
            ? ['name' => $customer->displayName(), 'line' => app(Customers::class)->summary($this->club(), $customer)]
            : ['name' => '', 'line' => 'New customer'];
    }

    #[Computed]
    public function club(): Club
    {
        return Club::current();
    }

    /**
     * Whether this is the website's counter for a club whose counter is the
     * club PC: floor changes made here would never reach the PC.
     */
    private function runsOnPc(): bool
    {
        return Mode::isCloud() && $this->club()->hasHub();
    }

    private function user(): User
    {
        return auth()->user();
    }

    private function open(?string $sheet, ?Station $station = null, ?Bill $bill = null, ?Booking $booking = null): void
    {
        $this->sheet = $sheet;
        $this->stationId = $station?->id;
        $this->billId = $bill?->id;
        $this->bookingId = $booking?->id;
        $this->clash = null;
        $this->creditRefusal = null;
        $this->customerId = null;
        $this->kitchenNote = '';
    }

    private function station(?int $id): Station
    {
        return $this->club()->stations()->findOrFail($id);
    }

    /**
     * What this bill shows about the kitchen: nothing on the website.
     *
     * @return ?array{unsent: array<string, int>, count: int, sent: list<string>, last: ?KitchenSlip}
     */
    private function kitchenData(Bill $bill): ?array
    {
        if (! Mode::isHub() || $bill->isCancelled()) {
            return null;
        }
        $unsent = collect(app(Kitchen::class)->unsent($bill))->mapWithKeys(fn (array $u) => [$u['line']->id => $u['qty']]);

        return [
            'unsent' => $unsent->all(),
            'count' => $unsent->sum(),
            'sent' => $bill->lines->where('sent_qty', '>', 0)->pluck('id')->all(),
            'last' => $this->lastSlip($bill),
        ];
    }

    private function lastSlip(Bill $bill): ?KitchenSlip
    {
        return KitchenSlip::where('bill_id', $bill->id)->orderByDesc('business_day')->orderByDesc('number')->first();
    }

    private function slip(string $id): KitchenSlip
    {
        return KitchenSlip::where('club_id', $this->club()->id)->findOrFail($id);
    }

    private function bill(?string $id): Bill
    {
        return Bill::where('club_id', $this->club()->id)->findOrFail($id);
    }

    private function booking(?string $id): Booking
    {
        return Booking::where('club_id', $this->club()->id)->with('station', 'customer')->findOrFail($id);
    }

    private function clashBooking(): Booking
    {
        abort_unless($this->clash, 404);

        return $this->booking($this->clash['booking_id']);
    }

    private function session(string $id): PlaySession
    {
        return PlaySession::where('club_id', $this->club()->id)->with('station')->findOrFail($id);
    }

    /**
     * Whether this counter is the club PC and can't reach the website now.
     */
    private function offline($now): bool
    {
        return Mode::isHub() && ! HubState::load()->isOnline($now);
    }

    private function minutesFromNow(int|string|null $minutes)
    {
        return ctype_digit((string) $minutes) && (int) $minutes > 0 ? now()->addMinutes((int) $minutes) : null;
    }

    /**
     * Rupees as typed ("250", "99.50") in paise; -1 when it isn't a number.
     */
    private static function paise(string $rupees): int
    {
        if (! preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', trim($rupees), $m)) {
            return -1;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    private function attempt(Closure $action): void
    {
        // A counter left open from before the pairing changes nothing.
        if ($this->runsOnPc()) {
            $this->sheet = null;
            $this->toast("The counter for {$this->club()->name} runs on the club PC.", 'error');

            return;
        }

        try {
            $action();
        } catch (CounterException|BookingException $e) {
            $this->toast($e->getMessage(), 'error');
        }
    }

    private function toast(string $text, string $kind = 'ok'): void
    {
        $this->dispatch('toast', kind: $kind, text: $text);
    }

    public static function money(int $paise): string
    {
        return Money::format($paise);
    }
}

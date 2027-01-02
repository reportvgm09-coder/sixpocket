<?php

namespace App\Livewire;

use App\Billing\BillSummary;
use App\Booking\Availability;
use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\BookingRules;
use App\Booking\CancelBooking;
use App\Booking\CreateBooking;
use App\Booking\OpeningHours;
use App\Counter\Actions;
use App\Counter\BlockStation;
use App\Counter\BookingClash;
use App\Counter\CancelPaidBill;
use App\Counter\CashDrawer;
use App\Counter\CountCash;
use App\Counter\CounterBoard;
use App\Counter\CounterException;
use App\Counter\DiscardBill;
use App\Counter\MarkNoShow;
use App\Counter\MoveBooking;
use App\Counter\MoveSession;
use App\Counter\OpenCafeBill;
use App\Counter\PayOutCash;
use App\Counter\SetExpectedEnd;
use App\Counter\SplitByPlayer;
use App\Counter\SwitchPlayers;
use App\Counter\UnblockStation;
use App\Counter\UndoPayOut;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Credit\TakeRepayment;
use App\Credit\UndoRepayment;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Hub\CounterRequests;
use App\Hub\HubState;
use App\Hub\HubStatus;
use App\Hub\OfflineLimits;
use App\Hub\PhoneBookings;
use App\Livewire\Concerns\AsksClubPc;
use App\Livewire\Concerns\ClosesMatches;
use App\Livewire\Concerns\ManagesLights;
use App\Livewire\Concerns\StartsMatches;
use App\Members\AddCustomer;
use App\Members\MakeMember;
use App\Members\NewLoginCode;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\KitchenSlip;
use App\Models\Membership;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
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
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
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
    use AsksClubPc, ClosesMatches, ManagesLights, StartsMatches;

    /** Which sheet is open: code, match, players, manage, bill, who-pays, split, block, bills, bookings, booking or phone. */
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

    /** The phone booking just made: the only time the counter shows a code. */
    #[Locked]
    public ?string $justBookedId = null;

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

    /** The café item waiting to hear which player it is for. */
    #[Locked]
    public ?int $askItemId = null;

    public string $discountType = 'amount';

    public string $discountValue = '';

    public string $discountReason = '';

    /** @var array{cash: string, upi: string, card: string, credit: string} rupees, as typed */
    public array $split = ['cash' => '', 'upi' => '', 'card' => '', 'credit' => ''];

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

    /** The mobile number typed on the bill sheet. */
    public string $customerPhone = '';

    #[Locked]
    public ?int $customerId = null;

    public string $customerSearch = '';

    // Add customer sheet
    public string $newName = '';

    public string $newPhone = '';

    public bool $newMember = false;

    public string $memberName = '';

    /** A login code just given, until their sheet is closed: it can't be read again. */
    public ?string $memberCode = null;

    public string $repayRupees = '';

    /** Becomes the next repayment's id, so a request sent twice records once. */
    #[Locked]
    public string $repayToken = '';

    public function boot(): void
    {
        abort_unless($this->user()->active && $this->user()->roleIn($this->club()), 403);
    }

    /** The owner's Home links straight to a table's Start, or its bill. */
    public function mount(): void
    {
        if ($station = request()->integer('start')) {
            $this->openStart($station);
        } elseif ($bill = request()->query('bill')) {
            $this->openBill((string) $bill);
        }
    }

    // ---------- sheets ----------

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
        $this->chosenBillId = null;
        $this->showBill($this->bill($billId));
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

    /** What was searched for, and not found, is most likely who to add. */
    public function openAddCustomer(): void
    {
        $typed = trim($this->customerSearch);
        $this->open('add-customer');
        $this->reset('newName', 'newPhone', 'newMember');
        if ($typed !== '' && $this->people() === []) {
            preg_match('/^[\d\s+\-()]+$/', $typed) ? $this->newPhone = $typed : $this->newName = mb_substr($typed, 0, 40);
        }
    }

    public function addCustomer(): void
    {
        $this->attempt(function () {
            $result = app(AddCustomer::class)->handle($this->club(), $this->newName, $this->newPhone, $this->newMember, $this->user());
            $this->openCustomer($result['customer']->id);
            $this->memberCode = $result['newCode'];
            $this->reset('newName', 'newPhone', 'newMember');
            $result['added']
                ? $this->toast($result['customer']->name.' added.')
                : $this->toast('That number is already here: '.$result['customer']->displayName().'. Nothing was changed.', 'error');
        });
    }

    public function openCustomer(int $id): void
    {
        $customer = Customer::findOrFail($id);
        $this->open('customer');
        $this->customerId = $customer->id;
        $this->reset('memberName', 'memberCode');
        $this->reset('repayRupees');
        $this->repayToken = strtolower((string) Str::ulid());
    }

    public function closeSheet(): void
    {
        $this->open(null);
    }

    // ---------- bookings ----------

    public function noShow(string $bookingId): void
    {
        $booking = $this->booking($bookingId);

        $this->attempt(function () use ($booking) {
            app(MarkNoShow::class)->handle($booking, $this->user());
            $this->toast(($booking->customerName() ?? 'The booking').' marked as a no-show.');
        });
    }

    public function moveBooking(int $toStationId): void
    {
        $booking = $this->booking($this->bookingId);
        $to = $this->station($toStationId);

        $this->attempt(function () use ($booking, $to) {
            app(MoveBooking::class)->handle($booking, $to, $this->user(), now());
            $this->toast('Moved '.self::bookingOf($booking)." to {$to->name}.");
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
            $this->justBookedId = $booking->id;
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
            $this->toast(ucfirst(self::bookingOf($booking)).' cancelled.');
        });
    }

    // ---------- sessions ----------

    public function stop(string $sessionId): void
    {
        $this->perform('stop', ['session_id' => $this->session($sessionId)->id], 'afterStop');
    }

    private function afterStop(array $done): void
    {
        $this->openBill($done['bill_id']);
        $this->toast($done['text']);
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
        $this->attempt(function () {
            $bill = app(OpenCafeBill::class)->handle($this->club(), $this->user());
            $this->openBill($bill->id);
        });
    }

    public function addItem(int $menuItemId): void
    {
        if ($this->playersToAsk($this->bill($this->billId))->isNotEmpty()) {
            $this->askItemId = $menuItemId;

            return;
        }
        $this->perform('add_item', ['bill_id' => $this->billId, 'item_id' => $menuItemId], 'say');
    }

    /** Adds the item just asked about: for one player, or shared when null. */
    public function addItemFor(?string $playerId = null): void
    {
        if ($this->askItemId === null) {
            return;
        }
        $itemId = $this->askItemId;
        $this->askItemId = null;
        $this->perform('add_item', ['bill_id' => $this->billId, 'item_id' => $itemId, 'player_id' => $playerId], 'say');
    }

    public function cancelAddItem(): void
    {
        $this->askItemId = null;
    }

    /**
     * The players a café item could be for, when there is a choice: on an open
     * table, until one of them is chosen to pay it all. Non-members are just
     * Player 1 and Player 2.
     *
     * @return Collection<int, array{id: string, name: string, team: ?string}>
     */
    private function playersToAsk(Bill $bill): Collection
    {
        if (! $bill->isOpen() || $bill->split_from_id !== null || $this->chosenBillId === $bill->id) {
            return collect();
        }
        $session = $bill->sessions()->latest('id')->first();
        if (! $session) {
            return collect();
        }
        if ($session->match_kind !== PlaySession::MEMBERS) {
            return collect(SplitByPlayer::session($bill) ? ['1', '2'] : [])->map(fn (string $n) => ['id' => $n, 'name' => "Player {$n}", 'team' => null]);
        }
        $players = $this->billPlayers($bill);
        $names = self::playerNames($players);

        return $players->count() > 1
            ? $players->map(fn (SessionPlayer $p) => ['id' => $p->id, 'name' => $names[$p->id], 'team' => $p->team])
            : collect();
    }

    public function removeItem(string $lineId): void
    {
        $this->perform('remove_item', ['bill_id' => $this->billId, 'line_id' => $lineId], 'say');
    }

    public function discount(): void
    {
        $value = trim($this->discountValue);
        $percent = $this->discountType === 'percent';
        $amount = $percent ? (ctype_digit($value) ? (int) $value : 0) : self::paise($value);
        if ($amount < 1 || ($percent && $amount > 100)) {
            $this->toast($percent ? 'Enter a percentage from 1 to 100.' : 'Enter the discount in rupees.', 'error');

            return;
        }

        $this->perform('discount', [
            'bill_id' => $this->billId, 'type' => $percent ? 'percent' : 'amount', 'value' => $amount, 'reason' => $this->discountReason,
        ], 'afterDiscount');
    }

    private function afterDiscount(array $done): void
    {
        $this->reset('discountValue', 'discountReason');
        $this->say($done);
    }

    public function clearDiscount(): void
    {
        $this->perform('clear_discount', ['bill_id' => $this->billId], 'say');
    }

    /**
     * Pays the whole bill one way, or (with no method) as typed in the split
     * fields. A one-tap payment carries the total the staff member saw, so a
     * bill changed from another device in the meantime is refused, not
     * recorded as paid at the new amount.
     */
    public function pay(?string $method = null, int $shownTotal = 0): void
    {
        $this->guard(function () use ($method, $shownTotal) {
            $payments = $method !== null ? [$method => $shownTotal] : [];
            foreach ($method === null ? $this->split : [] as $way => $rupees) {
                if (trim((string) $rupees) === '') {
                    continue;
                }
                $payments[$way] = self::paise((string) $rupees);
                if ($payments[$way] < 0) {
                    throw new CounterException('Enter amounts in rupees, like 250 or 99.50.');
                }
            }

            $this->perform('pay', [
                'bill_id' => $this->billId, 'payments' => $payments, 'total' => $shownTotal,
                'buyer_gstin' => $this->buyerGstin, 'buyer_name' => $this->buyerName,
            ], 'say');
        });
    }

    public function saveCustomer(): void
    {
        if (trim($this->customerPhone) === '') {
            $this->toast('Enter a 10-digit mobile number.', 'error');

            return;
        }
        $this->perform('customer', ['bill_id' => $this->billId, 'phone' => $this->customerPhone], 'afterCustomer');
    }

    private function afterCustomer(): void
    {
        $this->reset('customerPhone');
    }

    public function removeCustomer(): void
    {
        $this->perform('customer', ['bill_id' => $this->billId, 'phone' => ''], 'say');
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
            $this->memberCode = app(MakeMember::class)->handle($this->club(), $customer, $this->user(), $this->memberName)->newCode;
            $this->reset('memberName');
            $this->toast($customer->fresh()->name.' is a member now.');
        });
    }

    public function newLoginCode(): void
    {
        $customer = Customer::findOrFail($this->customerId);

        $this->attempt(function () use ($customer) {
            $this->memberCode = app(NewLoginCode::class)->handle($this->club(), $customer, $this->user());
            $this->toast('New login code made.');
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
        $remote = $this->runsOnPc();
        if ($remote) {
            app(CounterRequests::class)->watching($this->club());
            $this->takeAnswer();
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
            'remote' => $remote,
            'cannotAsk' => $remote ? $this->cannotAsk() : null,
            'board' => $board,
            'floor' => CounterBoard::floor($board['stations']),
            'now' => $now,
            'hub' => $hub,
            'failedSlips' => $hub === null ? collect() : KitchenSlip::where('club_id', $this->club()->id)
                ->whereNull('printed_at')->whereNull('dismissed_at')->orderBy('created_at')->get(),
            'owner' => Gate::allows('use-owner-pages'),
            'lights' => $this->lights($now),
            'waiting' => count(array_filter($board['open_bills'], fn ($b) => ! $b['running'])),
        ] + $this->sheetData($board, $now))->title($remote ? 'Tables' : 'Counter');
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
            'code', 'match', 'players' => $this->startData(),
            'manage' => $this->manageData($board),
            'bill' => $this->billData($now),
            'who-pays' => $this->whoPaysData($now),
            'split' => $this->splitData($now),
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

        $summary = BillSummary::for($bill, $now);
        $ask = $this->playersToAsk($bill);
        $askItem = $this->askItemId && $ask->isNotEmpty() ? MenuItem::where('club_id', $bill->club_id)->find($this->askItemId) : null;

        return [
            'bill' => $bill,
            'playerNames' => self::playerNames($this->billPlayers($bill)),
            'askPlayers' => $ask,
            'askItem' => $askItem,
            // Only a member has an account, and only up to the limit.
            'methods' => Arr::except(Payment::METHODS, 'credit'),
            'account' => $this->accountFor($bill, $summary['total_paise']),
            'needsPayers' => $this->needsPayers($bill),
            // Two non-members, stopped: one bill, or what each would pay.
            'byPlayer' => $bill->isOpen() && $bill->split_from_id === null && ! $summary['running'] && $summary['total_paise'] ? SplitByPlayer::preview($bill) : null,
            'asOne' => $this->chosenBillId === $bill->id,
            'membersMatch' => $bill->sessions->contains('match_kind', PlaySession::MEMBERS),
            'kitchen' => $this->kitchenData($bill),
            'customerLine' => $bill->customer ? app(Customers::class)->summary($this->club(), $bill->customer) : null,
            'label' => CounterBoard::label($bill),
            'summary' => $summary,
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
            'member' => $c->memberLabel($this->club()->id),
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

        return [
            'customer' => $customer,
            'membership' => Membership::current($club, $customer),
            'visits' => app(Customers::class)->visits($club, $customer),
            'visitWindow' => Mode::isHub() ? ' in '.config('sixpocket.hub.keep_days').' days' : '',
            'lastVisit' => app(Customers::class)->lastVisit($club, $customer),
            'spent' => (int) (clone $paid)->sum('total_paise'),
            'balance' => Balance::of($club, $customer),
            'limit' => $customer->isMember($club->id) ? (int) $club->credit_limit_paise : null,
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

    /** "yes" or "over" the limit for a member's bill; null when nobody's account can take it. */
    private function accountFor(Bill $bill, int $paise): ?string
    {
        if (! $bill->customer?->isMember($bill->club_id)) {
            return null;
        }

        return Balance::of($this->club(), $bill->customer) + $paise <= (int) $this->club()->credit_limit_paise ? 'yes' : 'over';
    }

    #[Computed]
    public function club(): Club
    {
        return Club::current();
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
        $this->justBookedId = null;
        $this->customerId = null;
        $this->kitchenNote = '';
        $this->askItemId = null;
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

    /**
     * Runs one of the counter's actions, then calls $then with its answer.
     *
     * @param  array<string, mixed>  $input
     */
    private function perform(string $name, array $input, string $then): void
    {
        $this->guard(function () use ($name, $input, $then) {
            if ($this->runsOnPc()) {
                $this->askPc($name, $input, $then);

                return;
            }

            try {
                $this->{$then}(app(Actions::class)->run($name, $input, $this->user(), now()));
            } catch (BookingClash $clash) {
                $this->showClash($clash);
            }
        });
    }

    private function say(array $done): void
    {
        if (isset($done['text'])) {
            $this->toast($done['text']);
        }
    }

    private function closeAndSay(array $done): void
    {
        $this->closeSheet();
        $this->toast($done['text']);
    }

    /** For what is done here and now: on the website, never past the club PC. */
    private function attempt(Closure $action): void
    {
        if ($this->runsOnPc()) {
            $this->sheet = null;
            $this->toast('Do that at the counter.', 'error');

            return;
        }

        $this->guard($action);
    }

    /** Says why something can't be done. */
    private function guard(Closure $action): void
    {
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

<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Counter\CounterException;
use App\Credit\Balance;
use App\Credit\Refund;
use App\Credit\RemoveCustomerDetails;
use App\Credit\TakeRepayment;
use App\Credit\WriteOff;
use App\Filament\Resources\Customers\CustomerResource;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Members\NewLoginCode;
use App\Members\SetMembership;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Membership;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\DB;

/**
 * One customer: their account and history, and what the owner can do to it.
 */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected string $view = 'filament.customers.view';

    public function getTitle(): string
    {
        return $this->getRecord()->displayName();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('makeMember')->label('Make member')->icon('heroicon-o-user-plus')->color('gray')
                ->visible(fn () => $this->customer()->phone !== null && $this->membership() === null)
                ->fillForm(fn () => [
                    'name' => $this->customer()->name === Customer::UNNAMED ? '' : $this->customer()->name,
                    'type' => Membership::MEMBER,
                ])
                ->schema([TextInput::make('name')->label('Name')->required()->minLength(2)->maxLength(40), ...$this->memberFields()])
                ->action(fn (array $data) => $this->attempt('They’re a member now', fn () => DB::transaction(function () use ($data) {
                    $member = app(MakeMember::class)->handle(Club::current(), $this->customer(), auth()->user(), $data['name']);
                    $this->setMembership($data);

                    return $member->newCode;
                }))),
            Action::make('newLoginCode')->label('New login code')->icon('heroicon-o-key')->color('gray')
                ->visible(fn () => $this->membership() !== null)
                ->requiresConfirmation()
                ->modalDescription('They get a new code to sign in with. The old one stops working, and they’re signed out on every phone.')
                ->action(fn () => $this->attempt('New code made', fn () => app(NewLoginCode::class)->handle(
                    Club::current(), $this->customer(), auth()->user(),
                ))),
            Action::make('memberSettings')->label('Member type')->icon('heroicon-o-check-badge')
                ->visible(fn () => $this->membership() !== null)
                ->fillForm(fn () => [
                    'type' => $this->customer()->memberLabel(Club::current()->id) === Membership::TYPES[Membership::EXCLUSIVE] ? Membership::EXCLUSIVE : Membership::MEMBER,
                ])
                ->schema($this->memberFields())
                ->action(fn (array $data) => $this->attempt('Saved', fn () => $this->setMembership($data))),
            Action::make('endMembership')->label('End membership')->icon('heroicon-o-user-minus')->color('gray')
                ->visible(fn () => $this->membership() !== null)
                ->requiresConfirmation()
                ->modalDescription('They’re signed out on every phone at once. They can still book with their number.')
                ->action(fn () => $this->attempt('Membership ended', fn () => app(EndMembership::class)->handle(
                    Club::current(), $this->customer(), auth()->user(),
                ))),
            Action::make('recordRepayment')->label('Record repayment')->icon('heroicon-o-banknotes')->color('gray')
                ->visible(fn () => $this->balance() > 0)
                ->modalDescription('For money paid to you directly. Money taken at the counter is recorded there.')
                ->schema([
                    $this->amount(),
                    Select::make('method')->label('Paid by')->required()->options(CreditEntry::METHODS)->default('upi'),
                ])
                ->action(fn (array $data) => $this->attempt('Recorded', fn () => app(TakeRepayment::class)->handle(
                    Club::current(), $this->customer(), $this->paise($data), $data['method'], auth()->user(), CreditEntry::PANEL,
                ))),
            Action::make('writeOff')->label('Write off')->icon('heroicon-o-x-circle')->color('gray')
                ->visible(fn () => $this->balance() > 0)
                ->schema([
                    $this->amount(),
                    TextInput::make('reason')->label('Why')->required()->maxLength(120),
                ])
                ->action(fn (array $data) => $this->attempt('Written off', fn () => app(WriteOff::class)->handle(
                    Club::current(), $this->customer(), $this->paise($data), $data['reason'], auth()->user(),
                ))),
            Action::make('recordRefund')->label('Record refund')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => $this->balance() < 0)
                ->modalDescription('For money you gave back. Cash from the drawer is also recorded with Pay out cash on the counter.')
                ->schema([$this->amount()])
                ->action(fn (array $data) => $this->attempt('Recorded', fn () => app(Refund::class)->handle(
                    Club::current(), $this->customer(), $this->paise($data), auth()->user(),
                ))),
            Action::make('deleteDetails')->label('Delete details')->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => $this->customer()->phone !== null)
                ->requiresConfirmation()
                ->modalDescription('Their name and number are removed. Bills keep the name printed on them.')
                ->action(fn () => $this->attempt('Details deleted', fn () => app(RemoveCustomerDetails::class)->handle($this->customer(), auth()->user()))),
        ];
    }

    protected function getViewData(): array
    {
        $club = Club::current();
        $customer = $this->customer();

        return [
            'customer' => $customer,
            'membership' => $this->membership(),
            'balance' => $this->balance(),
            'label' => $customer->memberLabel($club->id),
            'limit' => $customer->isMember($club->id) ? (int) $club->credit_limit_paise : null,
            'entries' => CreditEntry::where('club_id', $club->id)->where('customer_id', $customer->id)
                ->with('user', 'bill')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
            'bills' => Bill::where('club_id', $club->id)->where('customer_id', $customer->id)->where('status', '!=', Bill::SPLIT)
                ->orderByDesc('created_at')->limit(50)->get(),
            'games' => $customer->games()->where('play_sessions.club_id', $club->id)->with('station', 'players.customer')
                ->orderByDesc('started_at')->limit(50)->get(),
        ];
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getRecord();

        return $customer;
    }

    private function membership(): ?Membership
    {
        return Membership::current(Club::current(), $this->customer());
    }

    private function balance(): int
    {
        return Balance::of(Club::current(), $this->customer());
    }

    /** @return array<int, Component> */
    private function memberFields(): array
    {
        return [
            Select::make('type')->label('Type')->required()->options(Membership::TYPES)
                ->helperText(fn () => 'Every member can owe up to '.Money::format((int) Club::current()->credit_limit_paise).'. Change it in Booking rules.'),
        ];
    }

    private function setMembership(array $data): void
    {
        app(SetMembership::class)->handle(Club::current(), $this->customer(), auth()->user(), $data['type']);
    }

    private function amount(): TextInput
    {
        return TextInput::make('rupees')->label('Amount (₹)')->required()->numeric()->minValue(0.01)->maxValue(1000000);
    }

    private function paise(array $data): int
    {
        return (int) round((float) $data['rupees'] * 100);
    }

    /** Runs an account change and says what happened. A login code it returns is shown until closed. */
    private function attempt(string $done, Closure $change): void
    {
        try {
            $code = $change();
            $this->customer()->unsetRelation('memberships');
        } catch (CounterException $refused) {
            Notification::make()->danger()->title($refused->getMessage())->send();

            return;
        }
        Notification::make()->success()->title($done)->send();
        if (is_string($code)) {
            Notification::make()->success()->persistent()->title('Login code: '.$code)
                ->body('Give it to '.e($this->customer()->displayName()).' now: it won’t be shown again. They sign in with their mobile number and this code.')->send();
        }
    }
}

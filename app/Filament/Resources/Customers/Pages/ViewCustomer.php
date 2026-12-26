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
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Membership;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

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
            Action::make('creditLimit')->label('Credit limit')->icon('heroicon-o-check-badge')
                ->visible(fn () => $this->customer()->phone !== null)
                ->fillForm(fn () => [
                    'active' => (bool) $this->account()?->active,
                    'rupees' => $this->account() ? intdiv($this->account()->limit_paise, 100) : 2000,
                ])
                ->schema([
                    Toggle::make('active')->label('Can play on credit'),
                    TextInput::make('rupees')->label('Limit (₹)')->required()->integer()->minValue(0)->maxValue(1000000),
                ])
                ->action(fn (array $data) => $this->attempt('Saved', function () use ($data) {
                    $account = CreditAccount::updateOrCreate(
                        ['club_id' => Club::current()->id, 'customer_id' => $this->customer()->id],
                        ['active' => (bool) $data['active'], 'limit_paise' => (int) $data['rupees'] * 100],
                    );
                    Activity::record('credit.limit_set', $account, auth()->user(), [
                        'customer' => $this->customer()->displayName(), 'allowed' => $account->active, 'limit_paise' => $account->limit_paise,
                    ]);
                })),
            Action::make('makeMember')->label('Make member')->icon('heroicon-o-user-plus')->color('gray')
                ->visible(fn () => $this->customer()->phone !== null && $this->membership() === null)
                ->fillForm(fn () => ['name' => $this->customer()->name === Customer::UNNAMED ? '' : $this->customer()->name])
                ->schema([TextInput::make('name')->label('Name')->required()->minLength(2)->maxLength(40)])
                ->action(fn (array $data) => $this->attempt('They’re a member now', fn () => app(MakeMember::class)->handle(
                    Club::current(), $this->customer(), auth()->user(), $data['name'],
                ))),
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
            'account' => $this->account(),
            'entries' => CreditEntry::where('club_id', $club->id)->where('customer_id', $customer->id)
                ->with('user', 'bill')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
            'bills' => Bill::where('club_id', $club->id)->where('customer_id', $customer->id)
                ->orderByDesc('created_at')->limit(50)->get(),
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

    private function account(): ?CreditAccount
    {
        return CreditAccount::where('club_id', Club::current()->id)->where('customer_id', $this->customer()->id)->first();
    }

    private function amount(): TextInput
    {
        return TextInput::make('rupees')->label('Amount (₹)')->required()->numeric()->minValue(0.01)->maxValue(1000000);
    }

    private function paise(array $data): int
    {
        return (int) round((float) $data['rupees'] * 100);
    }

    /** Runs an account change and says what happened. */
    private function attempt(string $done, Closure $change): void
    {
        try {
            $change();
        } catch (CounterException $refused) {
            Notification::make()->danger()->title($refused->getMessage())->send();

            return;
        }
        Notification::make()->success()->title($done)->send();
    }
}

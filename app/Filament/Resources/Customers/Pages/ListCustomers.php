<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Counter\CounterException;
use App\Filament\Resources\Customers\CustomerResource;
use App\Members\AddCustomer;
use App\Models\Club;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addCustomer')->label('Add customer')->icon('heroicon-o-user-plus')
                ->modalWidth('md')->modalSubmitActionLabel('Add customer')
                ->schema([
                    TextInput::make('name')->label('Name')->required()->minLength(2)->maxLength(40)->autocomplete(false),
                    TextInput::make('phone')->label('Mobile number')->tel()->telRegex('/^[0-9+\s\-()]+$/')->required()->maxLength(16)
                        ->placeholder('98765 43210')->autocomplete(false),
                    Toggle::make('member')->label('Make them a member')
                        ->helperText('They get a login code, shown next, and can put bills on their account.'),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $result = app(AddCustomer::class)->handle(Club::current(), $data['name'], $data['phone'], (bool) $data['member'], auth()->user());
                    } catch (CounterException $refused) {
                        Notification::make()->danger()->title($refused->getMessage())->send();
                        $action->halt();
                    }

                    $customer = $result['customer'];
                    $result['added']
                        ? Notification::make()->success()->title($customer->name.' added')->send()
                        : Notification::make()->warning()->title('That number is already here')->body('It belongs to '.e($customer->displayName()).'. Nothing was changed.')->send();
                    if ($result['newCode']) {
                        Notification::make()->success()->persistent()->title('Login code: '.$result['newCode'])
                            ->body('Give it to '.e($customer->name).' now: it won’t be shown again. They sign in with their mobile number and this code.')->send();
                    }
                    $this->redirect(CustomerResource::getUrl('view', ['record' => $customer]));
                }),
        ];
    }
}

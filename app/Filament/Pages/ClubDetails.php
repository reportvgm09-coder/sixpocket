<?php

namespace App\Filament\Pages;

use App\Counter\PayBill;
use App\Models\Activity;
use App\Models\Club;
use App\Support\IndianMobile;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

/**
 * The club's contact details shown on the site, and the details a GST
 * invoice needs (admin design, 9.1).
 */
class ClubDetails extends SettingsPage
{
    protected static ?string $title = 'Club & GST details';

    protected static ?int $navigationSort = 8;

    protected function above(): array
    {
        return [View::make('filament.payment-checklist')->viewData(['checklist' => Club::current()->paymentChecklist()])];
    }

    protected function fields(): array
    {
        $mobile = fn (string $what) => fn () => function (string $attribute, mixed $value, Closure $fail) use ($what) {
            if (filled($value) && IndianMobile::normalize((string) $value) === null) {
                $fail("Enter the {$what} as a 10-digit mobile number.");
            }
        };

        return [
            Section::make('On the website')->schema([
                TextInput::make('name')->label('Club name')->required()->maxLength(80),
                Textarea::make('address')->rows(2)->maxLength(255),
                TextInput::make('phone')->label('Phone for calls')->tel()->rule($mobile('phone number')),
                TextInput::make('whatsapp')->label('WhatsApp number')->tel()->rule($mobile('WhatsApp number')),
                TextInput::make('maps_url')->label('Google Maps link')->url()->maxLength(255),
            ]),
            Section::make('On GST invoices')->schema([
                TextInput::make('legal_name')->label('Legal name')->maxLength(120),
                TextInput::make('gstin')->label('GSTIN')->maxLength(15)
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (filled($value) && ! preg_match(PayBill::GSTIN, strtoupper(trim((string) $value)))) {
                            $fail('This GSTIN doesn’t look right. It has 15 characters, like 27AAAAA0000A1Z5.');
                        }
                    }),
                TextInput::make('state')->maxLength(60),
                TextInput::make('state_code')->label('State code')->regex('/^\d{2}$/')
                    ->validationMessages(['regex' => 'Enter the 2-digit state code, like 27.'])
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        $gstin = strtoupper(trim((string) $get('gstin')));
                        if (filled($value) && strlen($gstin) === 15 && ! str_starts_with($gstin, (string) $value)) {
                            $fail('The GSTIN starts with the state code: '.substr($gstin, 0, 2).'.');
                        }
                    }),
                TextInput::make('invoice_prefix')->label('Invoice number prefix')->required()
                    ->regex('/^[A-Za-z0-9]{1,4}$/')
                    ->validationMessages(['regex' => 'Use 1 to 4 letters or digits.'])
                    ->helperText('A new prefix starts with the next financial year’s first invoice, so this year’s numbers stay in order.'),
            ]),
        ];
    }

    protected function load(): array
    {
        $club = Club::current();

        return [
            ...$club->only(['name', 'address', 'maps_url', 'legal_name', 'gstin', 'state', 'state_code', 'invoice_prefix']),
            'phone' => $club->phone ? substr($club->phone, 3) : null,
            'whatsapp' => $club->whatsapp ? substr($club->whatsapp, 2) : null,
        ];
    }

    protected function store(array $data): void
    {
        $club = Club::current();
        $phone = filled($data['phone']) ? IndianMobile::normalize($data['phone']) : null;
        $whatsapp = filled($data['whatsapp']) ? IndianMobile::normalize($data['whatsapp']) : null;

        $club->fill([
            ...array_map(fn ($v) => filled($v) ? trim((string) $v) : null, array_intersect_key($data, array_flip(['name', 'address', 'maps_url', 'legal_name', 'state', 'state_code']))),
            'gstin' => filled($data['gstin']) ? strtoupper(trim($data['gstin'])) : null,
            'invoice_prefix' => strtoupper($data['invoice_prefix']),
            'phone' => $phone,
            'whatsapp' => $whatsapp ? ltrim($whatsapp, '+') : null,
        ]);
        $fields = array_keys($club->getDirty());
        $club->save();

        if ($fields !== []) {
            Activity::record('club.changed', $club, auth()->user(), ['fields' => $fields]);
        }
    }
}

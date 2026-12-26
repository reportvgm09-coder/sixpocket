<?php

use App\Counter\OpenCafeBill;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\Club;
use App\Models\KitchenSlip;
use App\Models\User;
use App\Printing\PrinterSettings;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->chai = menuItem($this->club, 'Masala chai', 30);
    $this->printers = fakePrinters();
});

/** A café bill with two chais, open on a counter. */
function counterWithChai(): array
{
    $bill = app(OpenCafeBill::class)->handle(test()->club, test()->staff);
    $counter = Livewire::actingAs(test()->staff)->test(Counter::class)
        ->call('openBill', $bill->id)
        ->call('addItem', test()->chai->id)
        ->call('addItem', test()->chai->id);

    return [$counter, $bill];
}

function pcWithPrinters(): void
{
    pcState();
    (new PrinterSettings)->set('bill', 'POS-80');
    (new PrinterSettings)->set('kitchen', 'Kitchen-80');
}

test('an order is flagged until it is sent, with its note', function () {
    pcWithPrinters();
    [$counter] = counterWithChai();

    $counter->assertSee(['2 items not sent to the kitchen', 'Send to kitchen'])
        ->set('kitchenNote', 'less sugar')
        ->call('sendToKitchen')
        ->assertDispatched('toast', text: 'Kitchen slip 1 sent.')
        ->assertDontSee('not sent to the kitchen')
        ->assertSee(['in kitchen', 'Print kitchen slip again'])
        ->assertSet('kitchenNote', '');

    expect(KitchenSlip::firstOrFail()->note)->toBe('less sugar')->and($this->printers->printed)->toHaveCount(1);

    $counter->call('reprintSlip')->assertDispatched('toast', text: 'Kitchen slip 1 printed again.');
    expect($this->printers->printed[1]['html'])->toContain('COPY');
});

test('a paid bill can still be sent and is printed on the bill printer', function () {
    pcWithPrinters();
    [$counter, $bill] = counterWithChai();

    $counter->call('pay', 'cash', 6000)->assertSee('Send to kitchen')
        ->call('sendToKitchen')->assertDontSee('not sent to the kitchen')
        ->call('printBill')->assertDispatched('toast', text: 'Bill sent to POS-80.');

    expect($this->printers->printed)->toHaveCount(2)
        ->and($this->printers->printed[1]['printer'])->toBe('POS-80')
        ->and($this->printers->printed[1]['html'])->toContain($bill->fresh()->invoice_number);
});

test('a bill is not printed without a printer, while open, or silently when it fails', function () {
    pcWithPrinters();
    [$counter] = counterWithChai();

    $counter->call('printBill');
    expect($this->printers->printed)->toBe([]);

    $counter->call('pay', 'cash', 6000);
    (new PrinterSettings)->set('bill', null);
    $counter->call('printBill')->assertDispatched('toast', text: 'Choose a bill printer first.');

    (new PrinterSettings)->set('bill', 'POS-80');
    $this->printers->fails = true;
    $counter->call('printBill')->assertDispatched('toast', text: "The bill didn't print. Check the printer, then tap Print again.");
});

test('a slip that did not print stays on screen until it prints', function () {
    pcWithPrinters();
    [$counter] = counterWithChai();
    $this->printers->fails = true;

    $counter->call('sendToKitchen')->call('closeSheet')
        ->assertSeeHtml("Kitchen slip 1 didn't print")->assertSee(['Try again', 'Dismiss']);
    $id = KitchenSlip::firstOrFail()->id;

    $counter->call('retrySlip', $id)->assertSeeHtml("Kitchen slip 1 didn't print");

    $this->printers->fails = false;
    $counter->call('retrySlip', $id)->assertDontSeeHtml("didn't print");
    expect($this->printers->printed)->toHaveCount(1)->and(KitchenSlip::count())->toBe(1);
});

test('a dismissed slip goes, even after its bill is discarded', function () {
    pcWithPrinters();
    [$counter] = counterWithChai();
    $this->printers->fails = true;
    $counter->call('sendToKitchen');
    $bill = Bill::firstOrFail();
    $line = $bill->lines()->firstOrFail()->id;
    $counter->call('removeItem', $line)->call('removeItem', $line)->call('discardBill')
        ->assertSeeHtml("Kitchen slip 1 didn't print");

    KitchenSlip::all()->each(fn ($slip) => $counter->call('dismissSlip', $slip->id));

    $counter->assertDontSeeHtml("didn't print");
    expect(Bill::count())->toBe(0)->and(KitchenSlip::whereNull('dismissed_at')->count())->toBe(0);
});

test("another club's slip can't be touched", function () {
    pcWithPrinters();
    $other = Club::factory()->create();
    $slip = KitchenSlip::create([
        'club_id' => $other->id, 'bill_id' => '01JXXXXXXXXXXXXXXXXXXXXXXX', 'business_day' => '2026-12-10', 'number' => 1,
        'kind' => KitchenSlip::ORDER, 'items' => [['qty' => 1, 'name' => 'Tea']], 'place' => 'Café',
    ]);

    Livewire::actingAs($this->staff)->test(Counter::class)->call('dismissSlip', $slip->id)->assertStatus(404);

    expect($slip->fresh()->dismissed_at)->toBeNull();
});

test("the website's counter keeps the Print link and has no kitchen", function () {
    [$counter] = counterWithChai();

    $counter->assertDontSee(['Send to kitchen', 'not sent to the kitchen'])
        ->call('sendToKitchen')
        ->call('pay', 'cash', 6000)
        ->assertSeeHtml('?print=1')
        ->assertDontSee('Send to kitchen');

    expect(KitchenSlip::count())->toBe(0);
});

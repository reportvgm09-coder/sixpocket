<?php

use App\Livewire\Counter;
use App\Models\User;
use App\Printing\PrinterSettings;
use Livewire\Livewire;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->printers = fakePrinters();
});

test('staff on the club PC choose a printer for each job', function () {
    pcState();

    Livewire::actingAs($this->staff)->test(Counter::class)
        ->assertSee('Printers')
        ->call('openPrinters')
        ->assertSee(['Bills', 'Kitchen slips', 'POS-80', 'Kitchen-80', 'Test print'])
        ->call('choosePrinter', 'bill', 'POS-80')
        ->call('choosePrinter', 'kitchen', 'Kitchen-80');

    expect((new PrinterSettings)->bill())->toBe('POS-80')->and((new PrinterSettings)->kitchen())->toBe('Kitchen-80');
});

test('only a printer the PC has, or none, can be chosen', function () {
    pcState();

    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('choosePrinter', 'bill', 'POS-80')
        ->call('choosePrinter', 'bill', 'Somewhere else')
        ->call('choosePrinter', 'lights', 'POS-80');
    expect((new PrinterSettings)->bill())->toBe('POS-80');

    Livewire::actingAs($this->staff)->test(Counter::class)->call('choosePrinter', 'bill', '');
    expect((new PrinterSettings)->bill())->toBeNull();
});

test('a test print goes to the chosen printer and says if it did not', function () {
    pcState();
    (new PrinterSettings)->set('kitchen', 'Kitchen-80');
    $counter = Livewire::actingAs($this->staff)->test(Counter::class);

    $counter->call('testPrint', 'kitchen')->assertDispatched('toast', text: 'Test page sent to Kitchen-80.');
    expect($this->printers->printed)->toHaveCount(1)
        ->and($this->printers->printed[0]['printer'])->toBe('Kitchen-80')
        ->and($this->printers->printed[0]['html'])->toContain('Test print', 'Kitchen slips');

    $this->printers->fails = true;
    $counter->call('testPrint', 'kitchen')->assertDispatched('toast', text: "The test page didn't print.");
    $counter->call('testPrint', 'bill')->assertDispatched('toast', text: 'Choose a bill printer first.');
});

test("the website's counter has no printers", function () {
    Livewire::actingAs($this->staff)->test(Counter::class)
        ->assertDontSee('Printers')
        ->call('openPrinters')
        ->assertDontSee('Kitchen slips')
        ->call('choosePrinter', 'bill', 'POS-80')
        ->call('testPrint', 'bill');

    expect((new PrinterSettings)->bill())->toBeNull()->and($this->printers->printed)->toBe([]);
});

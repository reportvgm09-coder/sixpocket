<?php

use App\Hub\HubState;
use App\Printing\NativePrinters;
use App\Printing\PrinterSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['nativephp-internal.api_url' => 'http://localhost:4000/api/', 'nativephp-internal.secret' => 'test-secret']);
});

test('the page reaches the printer whole, with any character in it', function () {
    Http::fake(['*' => Http::response()]);
    $html = '<b style="color:#000">50% #1 चाय</b>';

    expect((new NativePrinters)->print('POS-80', $html))->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->url() === 'http://localhost:4000/api/system/print'
        && $r['printer'] === 'POS-80'
        && $r['html'] === rawurlencode($html)
        && ! str_contains($r['html'], '#')
        && $r['settings']['silent'] === true
        // Without this Electron lays the page out on a full sheet, not the roll.
        && $r['settings']['usePrinterDefaultPageSize'] === true
        && $r->hasHeader('X-NativePHP-Secret', 'test-secret'));
});

test('a refused print is reported, not thrown', function () {
    Http::fake(['*' => Http::response('', 500)]);

    expect((new NativePrinters)->print('POS-80', 'x'))->toBeFalse();
});

test('a desktop app that does not answer is a failed print and no printers', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    expect((new NativePrinters)->print('POS-80', 'x'))->toBeFalse()
        ->and((new NativePrinters)->all())->toBe([]);
});

test('printers are listed by their Windows name and label', function () {
    Http::fake(['*' => Http::response(['printers' => [['name' => 'POS_80', 'displayName' => 'POS-80']]])]);

    expect((new NativePrinters)->all())->toBe([['name' => 'POS_80', 'label' => 'POS-80']]);
});

test('the chosen printers are kept on the PC', function () {
    $settings = new PrinterSettings;
    expect($settings->bill())->toBeNull();

    $settings->set('bill', 'POS-80');
    $settings->set('kitchen', 'Kitchen-80');
    HubState::load()->save();

    expect($settings->bill())->toBe('POS-80')->and($settings->kitchen())->toBe('Kitchen-80');

    $settings->set('kitchen', null);
    expect($settings->kitchen())->toBeNull();
});

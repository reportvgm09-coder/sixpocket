<?php

use App\Billing\Discount;
use App\Counter\AddMenuItem;
use App\Counter\ApplyDiscount;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

/** ₹432 of snooker and a ₹120 sandwich, ₹52 off, paid ₹500 in cash at 8:12 PM. */
function paidBill(): Bill
{
    $staff = test()->staff;
    $session = app(StartSession::class)->handle(station('Snooker 1'), $staff);
    test()->travel(72)->minutes();
    $bill = app(StopSession::class)->handle($session, $staff);
    app(AddMenuItem::class)->handle($bill, menuItem(test()->club, 'Club sandwich', 120), $staff);
    app(ApplyDiscount::class)->handle($bill, Discount::amount(5200), 'Birthday', $staff);

    return app(PayBill::class)->handle($bill, ['cash' => 50000], $staff);
}

it('shows a paid bill as a GST tax invoice', function () {
    $bill = paidBill();

    $this->get("/i/{$bill->access_token}")
        ->assertOk()
        ->assertSeeInOrder(['The Six Pocket', 'Six Pocket Test Pvt Ltd', '1 Test Road, Mumbai', 'GSTIN 27AAAAA0000A1Z5', 'Maharashtra (27)'])
        ->assertSeeInOrder(['Tax invoice', 'SP1/2627/000001', '10 Dec 2026, 8:12 PM'])
        ->assertSeeInOrder(['Snooker 1 · 72 min', 'SAC 999692', '₹432', 'Club sandwich', 'SAC 996331', '₹120'])
        ->assertSeeInOrder(['Discount', 'Birthday', '-₹52'])
        ->assertSeeInOrder(['18%', '₹331.61', 'CGST 9%', '₹29.85', 'SGST 9%', '₹29.84'])
        ->assertSeeInOrder(['5%', '₹103.52', 'CGST 2.5%', '₹2.59', 'SGST 2.5%', '₹2.59'])
        ->assertSeeInOrder(['Round off', '₹0', 'Total', '₹500', 'Cash', '₹500']);
});

it('shows the buyer on a business GST bill', function () {
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($bill, menuItem($this->club, 'Water', 20), $this->staff);
    app(PayBill::class)->handle($bill, ['upi' => 2000], $this->staff, '27ABCDE1234F1Z5', 'Acme Traders');

    $this->get("/i/{$bill->access_token}")->assertSeeInOrder(['Billed to', 'Acme Traders', 'GSTIN 27ABCDE1234F1Z5']);
});

it('does not show an open bill or a wrong token', function () {
    $open = app(OpenCafeBill::class)->handle($this->club, $this->staff);

    $this->get("/i/{$open->access_token}")->assertNotFound();
    $this->get('/i/'.str_repeat('a', 40))->assertNotFound();
});

it('keeps invoices out of search engines and away from referrers', function () {
    $bill = paidBill();

    $this->get("/i/{$bill->access_token}")
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('prints itself when asked to', function () {
    $bill = paidBill();

    $autoPrint = "addEventListener('load', () => window.print())";

    $this->get("/i/{$bill->access_token}")->assertDontSee($autoPrint, false);
    $this->get("/i/{$bill->access_token}?print=1")->assertSee($autoPrint, false);
});

it('links to WhatsApp with the invoice number, total and link', function () {
    $bill = paidBill();
    $text = rawurlencode('The Six Pocket · Invoice SP1/2627/000001 · ₹500 · '.url("/i/{$bill->access_token}"));

    $this->get("/i/{$bill->access_token}")->assertSee("https://wa.me/?text={$text}", false);
});

it('offers print and WhatsApp on the counter once a bill is paid', function () {
    $water = menuItem($this->club, 'Water', 20);

    Livewire\Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openCafeBill')
        ->call('addItem', $water->id)
        ->call('pay', 'upi', 2000)
        ->assertSeeHtml('href="'.url('/i/'.Bill::sole()->access_token).'?print=1"')
        ->assertSeeHtml('https://wa.me/?text=');
});

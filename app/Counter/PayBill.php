<?php

namespace App\Counter;

use App\Billing\BillMath;
use App\Billing\InvoiceNumbers;
use App\Credit\Balance;
use App\Credit\CreditRefused;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Payment;
use App\Models\TaxCategory;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Takes payment and closes the bill as a GST tax invoice: the GST figures
 * are copied onto each line, the next invoice number is given, and the
 * bill is locked.
 */
final class PayBill
{
    public const GSTIN = '/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    public function __construct(private InvoiceNumbers $invoiceNumbers) {}

    /**
     * @param  array<string, int>  $payments  method (cash, upi, card, credit) => paise
     */
    public function handle(Bill $bill, array $payments, User $by, ?string $buyerGstin = null, ?string $buyerName = null, bool $override = false): Bill
    {
        $payments = $this->checkPayments($payments);
        [$buyerGstin, $buyerName] = $this->checkBuyer($buyerGstin, $buyerName);

        return DB::transaction(function () use ($bill, $payments, $by, $buyerGstin, $buyerName, $override) {
            $bill = Locks::openBill($bill);
            $club = $bill->club;

            if ($running = $bill->sessions()->whereNull('ended_at')->with('station')->first()) {
                throw new CounterException("Stop {$running->station->name} before taking payment.");
            }

            $lines = $bill->lines()->with('taxCategory')->get();
            if ($lines->isEmpty()) {
                throw new CounterException('This bill is empty.');
            }
            if ($missing = $club->missingGstDetails()) {
                throw new CounterException("Set the club's GST details first: ".implode(', ', $missing).'.');
            }
            $lines->pluck('taxCategory')->unique('id')->each(function (TaxCategory $category) {
                if ($category->rate_bp === null) {
                    throw new CounterException("Set a GST rate for {$category->name} first.");
                }
                if (blank($category->hsn_sac)) {
                    throw new CounterException("Set a SAC/HSN code for {$category->name} first.");
                }
            });

            $totals = BillMath::totals(
                $lines->map(fn (BillLine $l) => ['amount_paise' => $l->total_paise, 'rate_bp' => $l->taxCategory->rate_bp])->all(),
                $bill->discount(),
            );

            $paid = array_sum($payments);
            if ($paid !== $totals['total_paise']) {
                throw new CounterException('Payments add up to '.Money::format($paid).', the bill is '.Money::format($totals['total_paise']).'.');
            }

            if (isset($payments['credit'])) {
                $this->chargeCredit($bill, $payments['credit'], $by, $override);
            }

            foreach ($lines as $i => $line) {
                $gst = $totals['lines'][$i];
                $line->update([
                    'discount_share_paise' => $gst['discount_share_paise'],
                    'tax_rate_bp' => $line->taxCategory->rate_bp,
                    'hsn_sac' => $line->taxCategory->hsn_sac,
                    'taxable_paise' => $gst['taxable_paise'],
                    'cgst_paise' => $gst['cgst_paise'],
                    'sgst_paise' => $gst['sgst_paise'],
                ]);
            }

            foreach ($payments as $method => $amount) {
                $bill->payments()->create(['method' => $method, 'amount_paise' => $amount, 'user_id' => $by->id]);
            }

            $paidAt = now();
            $invoice = $this->invoiceNumbers->next($club, $paidAt);

            $bill->update([
                'status' => Bill::PAID,
                'subtotal_paise' => $totals['subtotal_paise'],
                'discount_paise' => $totals['discount_paise'],
                'round_off_paise' => $totals['round_off_paise'],
                'total_paise' => $totals['total_paise'],
                'invoice_number' => $invoice['number'],
                'financial_year' => $invoice['financial_year'],
                'buyer_gstin' => $buyerGstin,
                'buyer_name' => $buyerName,
                'closed_by' => $by->id,
                'paid_at' => $paidAt,
            ]);

            Activity::record('bill.paid', $bill, $by, [
                'invoice' => $invoice['number'], 'total_paise' => $totals['total_paise'], 'payments' => $payments,
            ]);

            return $bill->load('lines', 'payments');
        });
    }

    /**
     * Puts the amount on the customer's account. The account row is locked
     * first, so two bills can't both use the last of a limit.
     */
    private function chargeCredit(Bill $bill, int $paise, User $by, bool $override): void
    {
        $customer = $bill->customer;
        if (! $customer?->phone) {
            throw new CounterException("Add the customer's mobile number to use credit.");
        }
        if ($override && $by->roleIn($bill->club) !== Role::Owner) {
            throw new CreditRefused('Only the owner can allow this.');
        }

        $account = CreditAccount::where('club_id', $bill->club_id)->where('customer_id', $customer->id)->lockForUpdate()->first();
        $limit = $account?->active ? $account->limit_paise : null;
        $owed = Balance::of($bill->club, $customer);

        if ($limit === null || $owed + $paise > $limit) {
            if (! $override) {
                throw new CreditRefused($limit === null
                    ? "{$customer->displayName()} isn't approved for credit."
                    : "That's over {$customer->displayName()}'s limit. ".Money::format(max(0, $limit - $owed)).' of '.Money::format($limit).' left.');
            }
            Activity::record('credit.override', $bill, $by, ['customer' => $customer->displayName(), 'amount_paise' => $paise]);
        }

        CreditEntry::create([
            'club_id' => $bill->club_id, 'customer_id' => $customer->id, 'type' => CreditEntry::CHARGE,
            'amount_paise' => $paise, 'bill_id' => $bill->id, 'user_id' => $by->id, 'source' => CreditEntry::COUNTER,
        ]);
    }

    /**
     * @param  array<string, int>  $payments
     * @return array<string, int>
     */
    private function checkPayments(array $payments): array
    {
        $payments = array_filter($payments, fn ($amount) => (int) $amount !== 0);

        foreach ($payments as $method => $amount) {
            if (! array_key_exists($method, Payment::METHODS)) {
                throw new CounterException('Pay by cash, UPI or card.');
            }
            if ((int) $amount < 0) {
                throw new CounterException('A payment can\'t be less than ₹0.');
            }
        }
        if (count($payments) > 2) {
            throw new CounterException('Use at most 2 ways to pay.');
        }

        return array_map('intval', $payments);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function checkBuyer(?string $gstin, ?string $name): array
    {
        $gstin = strtoupper(trim((string) $gstin));
        $name = trim((string) $name);

        if ($gstin === '') {
            return [null, null];
        }
        if (! preg_match(self::GSTIN, $gstin)) {
            throw new CounterException("The buyer's GSTIN doesn't look right.");
        }
        if ($name === '') {
            throw new CounterException("Add the buyer's name for their GST bill.");
        }

        return [$gstin, $name];
    }
}

<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use App\Support\InvoiceMath;
use Illuminate\Validation\ValidationException;

/**
 * Puts customers' payments on their bills: the old balance from before this software first, then the
 * oldest bill is paid in full, then the next one. A payment can also be for certain bills; those come first.
 * Tax and non tax invoices count together. Every branch has its own accounts, so a payment only
 * settles bills of the branch that received it.
 */
class Settlement
{
    /**
     * Uses all money not on a bill yet: a new payment, or an advance when a new bill comes in.
     * What was settled before stays as it is. Call inside a transaction, after lock().
     */
    public function settle(Party $party, Branch $branch): void
    {
        $paise = fn (string|float|int|null $rupees) => (int) round((float) $rupees * 100);

        $receipts = Receipt::whereBelongsTo($party)->whereBelongsTo($branch)->whereNull('cancelled_at')
            ->withSum('allocations as used', 'amount')->orderBy('receipt_date')->orderBy('id')->get()
            ->filter(fn (Receipt $r) => $paise($r->amount) > $paise($r->used))->values();

        if ($receipts->isEmpty()) {
            return;
        }

        $customer = $party->fresh();
        $old = $customer->old_balance_branch_id === $branch->id ? $customer->oldBalanceDue() : 0.0;
        $bills = Bill::whereBelongsTo($party)->whereBelongsTo($branch)->open()->withReceived()->oldestFirst()->get()->toBase()
            ->map(fn ($bill) => ['id' => $bill->id, 'due' => $bill->balance()])->prepend(['id' => null, 'due' => $old]);
        $free = $paise($receipts[0]->amount) - $paise($receipts[0]->used);
        $r = 0;

        foreach ($bills as $bill) {
            $due = $paise($bill['due']);

            while ($due > 0 && isset($receipts[$r])) {
                $part = min($due, $free);
                $due -= $part;
                $free -= $part;
                $receipts[$r]->allocations()->create(['invoice_id' => $bill['id'], 'amount' => InvoiceMath::rupees($part), 'balance' => InvoiceMath::rupees($due)]);

                if ($free === 0 && isset($receipts[++$r])) {
                    $free = $paise($receipts[$r]->amount) - $paise($receipts[$r]->used);
                }
            }
        }
    }

    /**
     * Puts a payment on the bills it was made for, the oldest of them first. What is left over is for settle().
     * Call inside a transaction, after lock().
     *
     * @param  list<string>  $chosen  uids of bills, or Receipt::OLD_BALANCE
     */
    public function payFor(Receipt $receipt, array $chosen): void
    {
        if (! $chosen) {
            return;
        }

        $paise = fn (string|float $rupees) => (int) round((float) $rupees * 100);
        $party = $receipt->party->fresh();
        $due = Bill::whereBelongsTo($party)->whereBelongsTo($receipt->branch)->whereIn('uid', $chosen)->open()->withReceived()->oldestFirst()->get()->toBase()
            ->map(fn ($bill) => ['id' => $bill->id, 'due' => $paise($bill->balance())]);

        if (in_array(Receipt::OLD_BALANCE, $chosen, true) && $party->old_balance_branch_id === $receipt->branch_id && $party->oldBalanceDue() > 0) {
            $due->prepend(['id' => null, 'due' => $paise($party->oldBalanceDue())]);
        }

        if ($due->count() !== count($chosen)) {
            throw ValidationException::withMessages(['bills' => 'One of the chosen bills has nothing to pay any more. Choose again.']);
        }

        $free = $paise($receipt->amount);

        foreach ($due as $bill) {
            if ($part = min($bill['due'], $free)) {
                $free -= $part;
                $receipt->allocations()->create(['invoice_id' => $bill['id'], 'amount' => InvoiceMath::rupees($part), 'balance' => InvoiceMath::rupees($bill['due'] - $part)]);
            }
        }
    }

    /** After the old balance was changed: takes its payments back and divides them again. Call inside a transaction, after lock(). */
    public function resettleOldBalance(Party $party): void
    {
        $branches = Receipt::whereIn('id', $party->oldBalancePayments()->select('receipt_id'))->pluck('branch_id')->push($party->old_balance_branch_id)->filter()->unique();
        ReceiptAllocation::whereKey($party->oldBalancePayments()->pluck('id'))->delete();

        Branch::whereKey($branches->all())->get()->each(fn (Branch $branch) => $this->settle($party, $branch));
    }

    /** One change at a time to a customer's bills and payments, so no rupee is used twice. */
    public function lock(int ...$parties): void
    {
        sort($parties);
        Party::withTrashed()->whereKey($parties)->orderBy('id')->lockForUpdate()->get(['id']);
    }
}

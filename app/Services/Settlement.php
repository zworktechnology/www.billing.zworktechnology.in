<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\Party;
use App\Models\Receipt;
use App\Support\InvoiceMath;

/**
 * Puts customers' payments on their bills: the oldest bill is paid in full first, then the next one.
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

        $bills = Bill::whereBelongsTo($party)->whereBelongsTo($branch)->open()->withReceived()->oldestFirst()->get();
        $free = $paise($receipts[0]->amount) - $paise($receipts[0]->used);
        $r = 0;

        foreach ($bills as $bill) {
            $due = $paise($bill->balance());

            while ($due > 0 && isset($receipts[$r])) {
                $part = min($due, $free);
                $due -= $part;
                $free -= $part;
                $receipts[$r]->allocations()->create(['invoice_id' => $bill->id, 'amount' => InvoiceMath::rupees($part), 'balance' => InvoiceMath::rupees($due)]);

                if ($free === 0 && isset($receipts[++$r])) {
                    $free = $paise($receipts[$r]->amount) - $paise($receipts[$r]->used);
                }
            }
        }
    }

    /** One change at a time to a customer's bills and payments, so no rupee is used twice. */
    public function lock(int ...$parties): void
    {
        sort($parties);
        Party::withTrashed()->whereKey($parties)->orderBy('id')->lockForUpdate()->get(['id']);
    }
}

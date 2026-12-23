<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\Party;
use App\Models\Receipt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A customer's account, like a bank statement: every invoice (debit) and payment (credit) in date order
 * with the balance after it. A balance above zero is what the customer owes; below zero is their advance.
 * An old balance from before this software is billed on its own date.
 * Cancelled invoices and receipts are left out.
 */
class Ledger
{
    public readonly float $opening;

    /** @var list<array{date: CarbonImmutable, document: Bill|Receipt|null, branch: Branch|null, title: string, note: string, debit: float, credit: float, balance: float}> */
    public readonly array $rows;

    public readonly float $debit;

    public readonly float $credit;

    public readonly float $closing;

    /** Without $from it starts at the first invoice or payment. */
    public function __construct(public readonly Party $party, public readonly ?CarbonImmutable $from, public readonly CarbonImmutable $to, public readonly ?Branch $branch = null)
    {
        $old = $party->old_balance !== null && (! $branch || $branch->id === $party->old_balance_branch_id) ? (float) $party->old_balance : 0.0;
        $before = $from && $old && $party->old_balance_date->lt($from);
        $this->opening = $from ? round(($before ? $old : 0) + (float) $this->bills()->whereDate('invoice_date', '<', $from)->sum('net') - (float) $this->receipts()->whereDate('receipt_date', '<', $from)->sum('amount'), 2) : 0.0;

        $within = fn (Builder $query, string $column) => $query->when($from, fn ($q) => $q->whereDate($column, '>=', $from))
            ->whereDate($column, '<=', $to)->with('branch:id,code,name')->orderBy($column)->orderBy('id')->get();

        $bills = $within($this->bills(), 'invoice_date')->map(fn ($bill) => [
            'date' => $bill->invoice_date, 'document' => $bill, 'branch' => $bill->branch, 'title' => $bill::LABEL, 'note' => 'Project '.$bill->projectCode(),
            'debit' => (float) $bill->net, 'credit' => 0.0,
        ]);
        $receipts = $within($this->receipts()->with('allocations.invoice'), 'receipt_date')->map(fn ($receipt) => [
            'date' => $receipt->receipt_date, 'document' => $receipt, 'branch' => $receipt->branch, 'title' => 'Payment received', 'note' => self::note($receipt),
            'debit' => 0.0, 'credit' => (float) $receipt->amount,
        ]);

        $first = $old && ! $before && $party->old_balance_date->lte($to) ? [[
            'date' => $party->old_balance_date, 'document' => null, 'branch' => $party->oldBalanceBranch, 'title' => 'Old balance', 'note' => 'From earlier bills',
            'debit' => $old, 'credit' => 0.0,
        ]] : [];

        // The sort keeps the order of equal days, so an invoice comes before a payment made the same day.
        $balance = $this->opening;
        $this->rows = collect($first)->concat($bills)->concat($receipts)->sortBy(fn (array $row) => $row['date']->format('Y-m-d'))->values()
            ->map(function (array $row) use (&$balance) {
                $balance = round($balance + $row['debit'] - $row['credit'], 2);

                return $row + ['balance' => $balance];
            })->all();

        $this->debit = round((float) array_sum(array_column($this->rows, 'debit')), 2);
        $this->credit = round((float) array_sum(array_column($this->rows, 'credit')), 2);
        $this->closing = $balance;
    }

    /** "₹5,000.00 Dr" is owed by the customer, "₹5,000.00 Cr" is their advance. */
    public static function side(float $balance): string
    {
        return Money::inr(abs($balance)).($balance > 0 ? ' Dr' : ($balance < 0 ? ' Cr' : ''));
    }

    /** What the last line means for the customer. */
    public function closingLabel(): string
    {
        return $this->closing < 0 ? 'Advance' : 'Balance due';
    }

    /**
     * Every customer with a balance or anything billed or received in these dates, most owed first.
     *
     * @return Collection<int, array{party: Party, opening: float, debit: float, credit: float, closing: float}>
     */
    public static function customers(Period $period, ?Branch $branch = null): Collection
    {
        $sums = fn (string $model, string $date, string $amount, string $sign) => $model::query()->whereNull('cancelled_at')
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->when($sign === '<', fn ($q) => $q->whereDate($date, '<', $period->from), fn ($q) => $q->whereDate($date, '<=', $period->to)->when($period->from, fn ($w) => $w->whereDate($date, '>=', $period->from)))
            ->toBase()->groupBy('party_id')->selectRaw("party_id, sum({$amount}) as total")->pluck('total', 'party_id');

        $before = fn (string $model, string $date, string $amount) => $period->from ? $sums($model, $date, $amount, '<') : collect();
        [$oldBills, $oldReceipts] = [$before(Bill::class, 'invoice_date', 'net'), $before(Receipt::class, 'receipt_date', 'amount')];
        [$bills, $receipts] = [$sums(Bill::class, 'invoice_date', 'net', '<='), $sums(Receipt::class, 'receipt_date', 'amount', '<=')];

        $olds = Party::withTrashed()->whereNotNull('old_balance')->when($branch, fn ($q) => $q->where('old_balance_branch_id', $branch->id))
            ->whereDate('old_balance_date', '<=', $period->to)->pluck('old_balance_date', 'id');

        return Party::withTrashed()->whereKey(collect([$olds, $oldBills, $oldReceipts, $bills, $receipts])->flatMap->keys()->unique()->all())->get()->toBase()
            ->map(function (Party $party) use ($period, $olds, $oldBills, $oldReceipts, $bills, $receipts) {
                $old = $olds->has($party->id) ? (float) $party->old_balance : 0.0;
                $before = $old && $period->from && $party->old_balance_date->lt($period->from);
                $opening = round(($before ? $old : 0) + (float) ($oldBills[$party->id] ?? 0) - (float) ($oldReceipts[$party->id] ?? 0), 2);
                [$debit, $credit] = [round(($before ? 0 : $old) + (float) ($bills[$party->id] ?? 0), 2), round((float) ($receipts[$party->id] ?? 0), 2)];

                return ['party' => $party, 'opening' => $opening, 'debit' => $debit, 'credit' => $credit, 'closing' => round($opening + $debit - $credit, 2)];
            })
            ->filter(fn (array $row) => $row['opening'] || $row['debit'] || $row['credit'])
            ->sortBy([['closing', 'desc'], fn ($a, $b) => strcasecmp($a['party']->displayName(), $b['party']->displayName())])->values();
    }

    private function bills(): Builder
    {
        return $this->own(Bill::query());
    }

    private function receipts(): Builder
    {
        return $this->own(Receipt::query());
    }

    private function own(Builder $query): Builder
    {
        return $query->where('party_id', $this->party->id)->whereNull('cancelled_at')->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch->id));
    }

    /** "UPI UTR123 · for NT-2627-1226-001, advance" */
    private static function note(Receipt $receipt): string
    {
        $for = $receipt->allocations->map(fn ($part) => $part->label())->when($receipt->advance() > 0, fn ($list) => $list->push('advance'));

        return trim($receipt->methodLabel().' '.$receipt->reference).($for->isEmpty() ? '' : ' · for '.$for->implode(', '));
    }
}

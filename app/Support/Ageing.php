<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How long customers' unpaid invoices are waiting, as it was at the end of a day. Days count from
 * the due date, or from the invoice date when there is none. An old balance from before this software
 * counts from its own date.
 */
class Ageing
{
    /** key => [label, last day it covers] */
    public const BUCKETS = [
        'current' => ['Not due yet', 0], 'd30' => ['1–30 days', 30], 'd60' => ['31–60 days', 60],
        'd90' => ['61–90 days', 90], 'older' => ['Over 90 days', PHP_INT_MAX],
    ];

    /** @var Collection<int, array{bill: Bill|null, party_id: int, number: string, label: string, date: CarbonImmutable, due_date: CarbonImmutable|null, branch: Branch, total: float, received: float, days: int, bucket: string, balance: float}> longest waiting first */
    public readonly Collection $bills;

    /** @var Collection<int, float> customer id => money not on an invoice yet */
    public readonly Collection $advances;

    public function __construct(public readonly CarbonImmutable $date, private readonly ?Branch $branch = null, private readonly ?Party $party = null)
    {
        $this->bills = $this->own(Bill::query())->whereDate('invoice_date', '<=', $date)
            ->select(['id', 'uid', 'type', 'number', 'month', 'project_number', 'branch_id', 'party_id', 'invoice_date', 'due_date', 'net', 'cancelled_at'])
            ->withSum(['payments as received' => fn ($q) => $q->whereHas('receipt', fn ($r) => $r->whereDate('receipt_date', '<=', $date))], 'amount')
            ->withCasts(['received' => 'float'])
            ->with(['party', 'branch:id,code,name'])->oldestFirst()->get()->toBase()
            ->map(function ($bill) use ($date) {
                $days = (int) ($bill->due_date ?? $bill->invoice_date)->diffInDays($date);

                return [
                    'bill' => $bill, 'party_id' => $bill->party_id, 'number' => $bill->number, 'label' => $bill::LABEL, 'date' => $bill->invoice_date, 'due_date' => $bill->due_date, 'branch' => $bill->branch,
                    'total' => (float) $bill->net, 'received' => (float) $bill->received, 'days' => $days, 'bucket' => self::bucket($days), 'balance' => round((float) $bill->net - (float) $bill->received, 2),
                ];
            })->concat($this->oldBalances())
            ->filter(fn (array $row) => $row['balance'] > 0)->sortByDesc('days')->values();

        $receipts = fn () => $this->own(Receipt::query())->whereDate('receipt_date', '<=', $date);
        $used = ReceiptAllocation::query()->join('receipts', 'receipts.id', '=', 'receipt_allocations.receipt_id')
            ->whereIn('receipts.id', $receipts()->select('id'))
            ->where(fn ($q) => $q->whereHas('invoice', fn ($i) => $i->whereDate('invoice_date', '<=', $date))
                ->orWhere(fn ($old) => $old->whereNull('invoice_id')->whereIn('receipts.party_id', Party::withTrashed()->whereDate('old_balance_date', '<=', $date)->select('id'))))
            ->groupBy('receipts.party_id')->selectRaw('receipts.party_id, sum(receipt_allocations.amount) as used')->pluck('used', 'party_id');

        $this->advances = $receipts()->groupBy('party_id')->selectRaw('party_id, sum(amount) as paid')->pluck('paid', 'party_id')
            ->map(fn ($paid, $id) => round((float) $paid - (float) ($used[$id] ?? 0), 2))->filter(fn (float $left) => $left > 0);
    }

    public static function bucket(int $days): string
    {
        foreach (self::BUCKETS as $key => [, $last]) {
            if ($days <= $last) {
                return $key;
            }
        }
    }

    /**
     * One row per customer, most owed first. Customers with only an advance come last.
     *
     * @return Collection<int, array{party: Party, buckets: array<string, float>, due: float, advance: float, net: float, invoices: int}>
     */
    public function customers(): Collection
    {
        $bills = $this->bills->groupBy(fn (array $row) => $row['party_id']);
        $parties = Party::withTrashed()->whereKey($bills->keys()->concat($this->advances->keys())->unique()->all())->get();

        return $parties->toBase()->map(function (Party $party) use ($bills) {
            $rows = $bills->get($party->id, collect());
            $due = round((float) $rows->sum('balance'), 2);
            $advance = $this->advances->get($party->id, 0.0);

            return ['party' => $party, 'buckets' => self::sums($rows), 'due' => $due, 'advance' => $advance, 'net' => round($due - $advance, 2), 'invoices' => $rows->whereNotNull('bill')->count()];
        })->sortBy([['due', 'desc'], ['advance', 'desc']])->values();
    }

    /** @return array<string, float> what is waiting in each group of days */
    public function totals(): array
    {
        return self::sums($this->bills);
    }

    public function due(): float
    {
        return round((float) $this->bills->sum('balance'), 2);
    }

    public function advance(): float
    {
        return round((float) $this->advances->sum(), 2);
    }

    /** @return array<string, float> */
    private static function sums(Collection $rows): array
    {
        return collect(self::BUCKETS)
            ->map(fn ($bucket, string $key) => round((float) $rows->where('bucket', $key)->sum('balance'), 2))->all();
    }

    /** What was left of customers' old balances on that day. @return Collection<int, array<string, mixed>> */
    private function oldBalances(): Collection
    {
        return Party::withTrashed()->whereNotNull('old_balance')->whereDate('old_balance_date', '<=', $this->date)->with('oldBalanceBranch:id,code,name')
            ->when($this->branch, fn ($q) => $q->where('old_balance_branch_id', $this->branch->id))
            ->when($this->party, fn ($q) => $q->whereKey($this->party->id))->get()->toBase()
            ->map(function (Party $party) {
                $received = (float) $party->oldBalancePayments()->whereHas('receipt', fn ($q) => $q->whereDate('receipt_date', '<=', $this->date))->sum('amount');
                $days = (int) $party->old_balance_date->diffInDays($this->date);

                return [
                    'bill' => null, 'party_id' => $party->id, 'number' => 'Old balance', 'label' => 'From earlier bills', 'date' => $party->old_balance_date, 'due_date' => null, 'branch' => $party->oldBalanceBranch,
                    'total' => (float) $party->old_balance, 'received' => $received, 'days' => $days, 'bucket' => self::bucket($days), 'balance' => round((float) $party->old_balance - $received, 2),
                ];
            });
    }

    private function own(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')
            ->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch->id))
            ->when($this->party, fn ($q) => $q->where('party_id', $this->party->id));
    }
}

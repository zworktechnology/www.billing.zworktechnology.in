<?php

namespace App\Support;

use App\Models\BankEntry;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each customer brings in and costs, and what each vendor is paid.
 *
 * Profit = collected - the GST in it - what was spent on the customer (client payments). Unpaid invoices are
 * not profit yet, and GST is never income.
 * Money can also be entered in a bank account or expense with only a name. It counts for the customer or
 * vendor with exactly that name, unless two of them have it.
 */
final class Performance
{
    /** @var array<string, array<string, int|null>> type => name => id */
    private array $names = [];

    public function __construct(private readonly Period $period, private readonly ?Branch $branch = null) {}

    /**
     * Everyone with something to show. What they owe is as of today, the rest is within the dates.
     *
     * @return Collection<int, array{party: Party, invoices: int, billed: float, collected: float, gst: float, direct: float, spent: float, profit: float, margin: float|null, due: float, days: int|null, last: CarbonImmutable|null}> by customer id
     */
    public function customers(): Collection
    {
        $billed = $this->within($this->bills(), 'invoice_date')->toBase()->groupBy('party_id')
            ->selectRaw('party_id, count(*) as number, sum(net) as total')->get()->keyBy('party_id');
        $last = $this->bills()->toBase()->groupBy('party_id')->selectRaw('party_id, max(invoice_date) as last')->pluck('last', 'party_id');
        $received = $this->within($this->receipts(), 'receipt_date')->toBase()->groupBy('party_id')->selectRaw('party_id, sum(amount) as total')->pluck('total', 'party_id');
        $direct = $this->byName('customer', $this->within($this->directReceipts(), 'entry_date')->get(['person', 'amount']), 'person')->map->sum('amount');
        $spent = $this->within($this->expenses(), 'expense_date')->whereNotNull('party_id')->toBase()->groupBy('party_id')->selectRaw('party_id, sum(amount) as total')->pluck('total', 'party_id');
        $due = (new Ageing(CarbonImmutable::today(), $this->branch))->bills->groupBy(fn ($row) => $row['bill']->party_id)->map->sum('balance');
        $payments = $this->payments();

        return Party::withTrashed()->where('type', 'customer')->get()->toBase()->keyBy('id')->map(function (Party $party, int $id) use ($billed, $last, $received, $direct, $spent, $due, $payments) {
            $collected = round((float) $received->get($id) + (float) $direct->get($id), 2);
            $gst = round((float) ($payments->get($id)['gst'] ?? 0), 2);
            $income = round($collected - $gst, 2);
            $cost = round((float) $spent->get($id), 2);

            return [
                'party' => $party,
                'invoices' => (int) $billed->get($id)?->number,
                'billed' => round((float) $billed->get($id)?->total, 2),
                'collected' => $collected,
                'gst' => $gst,
                'direct' => round((float) $direct->get($id), 2),
                'spent' => $cost,
                'profit' => round($income - $cost, 2),
                'margin' => $income > 0 ? round(($income - $cost) / $income * 100, 1) : null,
                'due' => round((float) $due->get($id), 2),
                'days' => $payments->get($id)['days'] ?? null,
                'last' => $last->has($id) ? CarbonImmutable::parse($last->get($id)) : null,
            ];
        })->filter(fn (array $row) => $row['billed'] || $row['collected'] || $row['spent'] || $row['due']);
    }

    /**
     * Everyone who was paid, most first.
     *
     * @return Collection<int, array{party: Party, paid: float, payments: int, customers: int, last: CarbonImmutable}> by vendor id
     */
    public function vendors(): Collection
    {
        $payments = $this->vendorPayments();

        return Party::withTrashed()->whereKey($payments->keys()->all())->get()->toBase()->keyBy('id')->map(fn (Party $party, int $id) => [
            'party' => $party,
            'paid' => round((float) $payments[$id]->sum('amount'), 2),
            'payments' => $payments[$id]->count(),
            'customers' => $payments[$id]->pluck('party_id')->filter()->unique()->count(),
            'last' => $payments[$id]->max('date'),
        ])->sortByDesc('paid');
    }

    /**
     * The whole company in these dates.
     *
     * @param  Collection<int, array<string, mixed>>  $customers  from customers()
     * @return array{billed: float, collected: float, gst: float, direct: float, spent: float, profit: float, office: float, left: float}
     */
    public function totals(Collection $customers): array
    {
        $sum = fn (string $key) => round((float) $customers->sum($key), 2);
        $office = round((float) $this->within($this->expenses(), 'expense_date')->whereNull('party_id')->sum('amount'), 2);

        return ['billed' => $sum('billed'), 'collected' => $sum('collected'), 'gst' => $sum('gst'), 'direct' => $sum('direct'), 'spent' => $sum('spent'), 'profit' => $sum('profit'), 'office' => $office, 'left' => round($sum('profit') - $office, 2)];
    }

    /** One customer's money by month. @return array<string, mixed>|null */
    public function customerChart(Party $party): ?array
    {
        $receipts = $this->receipts()->where('party_id', $party->id)->get(['receipt_date', 'amount'])->toBase()->map(fn ($r) => ['date' => $r->receipt_date, 'amount' => (float) $r->amount]);
        $direct = $this->directReceipts()->get(['person', 'entry_date', 'amount'])->toBase()->filter(fn ($e) => $this->idOf('customer', $e->person) === $party->id)
            ->map(fn ($e) => ['date' => $e->entry_date, 'amount' => (float) $e->amount]);

        return MonthChart::make($this->period, [
            'billed' => [$this->bills()->where('party_id', $party->id), 'invoice_date', 'net'],
            'received' => self::byMonth($receipts->concat($direct)),
            'spent' => [$this->expenses()->where('party_id', $party->id), 'expense_date', 'amount'],
        ], ['received' => 'Collected']);
    }

    /** What a vendor was paid by month. @return array<string, mixed>|null */
    public function vendorChart(Party $vendor): ?array
    {
        return MonthChart::make($this->period, ['spent' => self::byMonth((new self(Period::all(), $this->branch))->vendorPayments()->get($vendor->id, collect()))], ['spent' => 'Paid']);
    }

    /** @param  Collection<int, array{date: CarbonImmutable, amount: float}>  $payments  @return Collection<string, float> */
    private static function byMonth(Collection $payments): Collection
    {
        return $payments->groupBy(fn ($p) => $p['date']->format('Y-m'))->map(fn ($month) => (float) $month->sum('amount'));
    }

    /** What was spent on a customer, by who was paid. @return Collection<string, float> */
    public function spentOn(Party $party): Collection
    {
        return $this->within($this->expenses(), 'expense_date')->where('party_id', $party->id)->with('vendor')->get()->toBase()
            ->groupBy(fn (Expense $e) => $e->payee() ?? 'Not entered')->map(fn ($group) => round((float) $group->sum('amount'), 2))->sortDesc();
    }

    /** The customers a vendor's payments were for. @return Collection<string, float> */
    public function paidFor(Party $vendor): Collection
    {
        $payments = $this->vendorPayments()->get($vendor->id, collect());
        $names = Party::withTrashed()->whereKey($payments->pluck('party_id')->filter()->unique()->all())->get()->keyBy('id');

        return $payments->groupBy(fn ($p) => $p['party_id'] ? $names[$p['party_id']]->displayName() : 'Your own company')
            ->map(fn ($group) => round((float) $group->sum('amount'), 2))->sortDesc();
    }

    /** The expenses that were paid to a vendor, chosen or typed by name. */
    public static function expensesOf(Party $vendor): Builder
    {
        $names = (new self(Period::all()))->namesOf($vendor);

        return Expense::query()->where(fn (Builder $q) => $q->where('vendor_id', $vendor->id)
            ->when($names, fn ($q) => $q->orWhere(fn ($n) => $n->whereNull('vendor_id')->whereIn(DB::raw('lower(trim(paid_to))'), $names))));
    }

    /** Vendor id => what was paid to them. @return Collection<int, Collection<int, array{amount: float, date: CarbonImmutable, party_id: int|null}>> */
    private function vendorPayments(): Collection
    {
        $expenses = $this->within($this->expenses(), 'expense_date')->where(fn ($q) => $q->whereNotNull('vendor_id')->orWhereNotNull('paid_to'))->get(['vendor_id', 'party_id', 'paid_to', 'amount', 'expense_date'])->toBase()
            ->map(fn ($e) => ['id' => $e->vendor_id ?? $this->idOf('vendor', $e->paid_to), 'amount' => (float) $e->amount, 'date' => $e->expense_date, 'party_id' => $e->party_id]);

        return $expenses->whereNotNull('id')->groupBy('id');
    }

    /** The GST inside the receipts, and days from invoice to payment where larger payments weigh more. @return Collection<int, array{gst: float, days: int|null}> by customer id */
    private function payments(): Collection
    {
        return ReceiptAllocation::query()->whereIn('receipt_id', $this->within($this->receipts(), 'receipt_date')->select('id'))
            ->with(['receipt:id,party_id,receipt_date', 'invoice'])->get()->toBase()->filter(fn ($a) => $a->invoice !== null)
            ->groupBy(fn ($a) => $a->receipt->party_id)->map(function ($paid) {
                $weight = $paid->sum(fn ($a) => (float) $a->amount);

                return [
                    'gst' => $paid->sum(fn ($a) => (float) $a->invoice->net > 0 ? (float) $a->amount * (float) $a->invoice->tax / (float) $a->invoice->net : 0),
                    'days' => $weight > 0 ? (int) round($paid->sum(fn ($a) => max(0, $a->invoice->invoice_date->diffInDays($a->receipt->receipt_date)) * (float) $a->amount) / $weight) : null,
                ];
            });
    }

    /** Money from customers that was entered in a bank account without a receipt. */
    private function directReceipts(): Builder
    {
        return $this->own(BankEntry::query())->where('direction', 'in')->where('category', 'customer')->whereNull('transfer')->whereNotNull('person')->whereDoesntHave('receipt');
    }

    /** @param  Collection<int, mixed>  $records  @return Collection<int, Collection<int, mixed>> by id */
    private function byName(string $type, Collection $records, string $column): Collection
    {
        return $records->toBase()->groupBy(fn ($r) => $this->idOf($type, $r->$column) ?? 0)->forget(0);
    }

    private function idOf(string $type, ?string $name): ?int
    {
        return $this->names($type)[self::plain($name)] ?? null;
    }

    /** @return list<string> the names that mean this vendor and nobody else */
    private function namesOf(Party $party): array
    {
        return array_values(array_filter(array_unique(array_map(self::plain(...), [$party->company_name, $party->name])), fn ($n) => $n !== '' && $this->idOf($party->type, $n) === $party->id));
    }

    /** Business and personal names. Null when two have the same. @return array<string, int|null> */
    private function names(string $type): array
    {
        if (! isset($this->names[$type])) {
            $this->names[$type] = [];

            foreach (Party::withTrashed()->where('type', $type)->get(['id', 'name', 'company_name']) as $party) {
                foreach (array_unique(array_map(self::plain(...), array_filter([$party->company_name, $party->name]))) as $name) {
                    $this->names[$type][$name] = array_key_exists($name, $this->names[$type]) ? null : $party->id;
                }
            }
        }

        return $this->names[$type];
    }

    private static function plain(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    private function bills(): Builder
    {
        return $this->own(Bill::query())->whereNull('cancelled_at');
    }

    private function receipts(): Builder
    {
        return $this->own(Receipt::query())->whereNull('cancelled_at');
    }

    private function expenses(): Builder
    {
        return $this->own(Expense::query());
    }

    private function own(Builder $query): Builder
    {
        return $query->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch->id));
    }

    private function within(Builder $query, string $column): Builder
    {
        return $this->period->within($query, $column);
    }
}

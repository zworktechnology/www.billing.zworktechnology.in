<?php

namespace App\Support;

use App\Models\BankAccount;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Domain;
use App\Models\Expense;
use App\Models\FinancialYear;
use App\Models\GstFiling;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\CurrentBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Records;
use Illuminate\Support\Collection;

/**
 * What the dashboard shows. Every part is null when the person's role doesn't include the pages it
 * comes from, so nobody sees a total here that they can't open. Without a branch it covers all of them.
 */
final class Dashboard
{
    /** How many days ahead GST returns and special days are shown. */
    private const GST_DAYS = 30;

    private const SPECIAL_DAYS = 14;

    /** @var list<string> the types of invoice this person may see */
    private readonly array $types;

    private readonly CarbonImmutable $today;

    /** @var Records<int, BankAccount>|null */
    private ?Records $accounts = null;

    public function __construct(private readonly User $user, private readonly Period $period, private readonly ?Branch $branch = null)
    {
        $this->today = CarbonImmutable::today();
        $this->types = array_values(array_map(fn ($m) => $m::DOCUMENT, array_filter([TaxInvoice::class, NonTaxInvoice::class], fn ($m) => $user->can($m::MODULE.'.view'))));
    }

    /** The numbers at the top. @return array<string, array{label: string, value: float, note: string, url: string}> */
    public function figures(): array
    {
        $figures = [];
        $all = ['branch' => $this->branch ? 'this' : 'all'];

        if ($this->types) {
            $sum = $this->within($this->bills(), 'invoice_date')->toBase()->selectRaw('count(*) as number, sum(net) as net, sum(tax) as tax')->first();
            $figures['billed'] = [
                'label' => 'Billed', 'value' => (float) $sum->net, 'url' => $this->billsUrl($all + $this->period->query()),
                'note' => self::count($sum->number, 'invoice').((float) $sum->tax > 0 ? ', GST '.Money::inr($sum->tax) : ''),
            ];
        }

        if ($this->user->can('payment-receipts.view')) {
            $sum = $this->within($this->receipts(), 'receipt_date')->toBase()->selectRaw('count(*) as number, sum(amount) as total')->first();
            $figures['received'] = ['label' => 'Received', 'value' => (float) $sum->total, 'url' => route('payment-receipts.index', $all + $this->period->query()), 'note' => self::count($sum->number, 'payment')];
        }

        if ($this->user->can('expenses.view')) {
            $sum = $this->within($this->expenses(), 'expense_date')->toBase()->selectRaw('count(*) as number, sum(amount) as total')->first();
            $figures['spent'] = ['label' => 'Spent', 'value' => (float) $sum->total, 'url' => $this->expensesUrl(), 'note' => self::count($sum->number, 'expense')];
        }

        if ($this->types) {
            $open = $this->bills()->open();
            $old = Party::oldBalances($this->branch);
            $figures['due'] = [
                'label' => 'To receive', 'value' => round(Bill::outstanding(clone $open) + $old, 2), 'url' => $this->user->can('reports.ageing') ? $this->report('ageing.index') : $this->billsUrl($all + ['period' => 'all']),
                'note' => self::count($open->count(), 'unpaid invoice').' today'.($old > 0 ? ', old balance '.Money::inr($old) : ''),
            ];
        }

        return $figures;
    }

    /** Money by month. @return array<string, mixed>|null see MonthChart::make() */
    public function chart(): ?array
    {
        return MonthChart::make($this->period, array_filter([
            'billed' => $this->types ? [$this->bills(), 'invoice_date', 'net'] : null,
            'received' => $this->user->can('payment-receipts.view') ? [$this->receipts(), 'receipt_date', 'amount'] : null,
            'spent' => $this->user->can('expenses.view') ? [$this->expenses(), 'expense_date', 'amount'] : null,
        ]));
    }

    /** @return Collection<int, array{label: string, value: float, url: string}>|null what was spent on, most first */
    public function spending(): ?Collection
    {
        if (! $this->user->can('expenses.view')) {
            return null;
        }

        $sums = $this->within($this->expenses(), 'expense_date')->toBase()->groupBy('type')->selectRaw('type, sum(amount) as total')->pluck('total', 'type');

        return $sums->map(fn ($total, string $type) => ['label' => Expense::TYPES[$type]['label'], 'value' => (float) $total, 'url' => $this->expensesUrl($type)])->sortByDesc('value')->values();
    }

    /** @return array{buckets: list<array{label: string, value: float}>, customers: Collection<int, array<string, mixed>>, due: float}|null */
    public function ageing(): ?array
    {
        if (! $this->user->can('reports.ageing')) {
            return null;
        }

        $ageing = new Ageing($this->today, $this->branch);
        $totals = $ageing->totals();

        return [
            'buckets' => array_map(fn ($key) => ['label' => Ageing::BUCKETS[$key][0], 'value' => $totals[$key]], array_keys(Ageing::BUCKETS)),
            'customers' => $ageing->customers()->where('due', '>', 0)->take(5)->values(),
            'due' => $ageing->due(),
        ];
    }

    /** @return array{accounts: Records<int, BankAccount>, available: float}|null */
    public function banks(): ?array
    {
        if (! $this->user->can('banks.view')) {
            return null;
        }

        return ['accounts' => $this->accounts(), 'available' => round((float) $this->accounts()->reject->isCard()->sum(fn ($a) => $a->balance()), 2)];
    }

    /**
     * What has to be done, then what is coming up by date.
     *
     * @return list<array{icon: string, tone: string, title: string, note: string, side: string, url: string|null}>|null
     */
    public function reminders(): ?array
    {
        $may = fn (string $permission) => $this->user->can($permission);

        if (! $this->types && ! $may('banks.view') && ! $may('proformas.view') && ! $may('financial-years.view') && ! $may('customers.view') && ! $may('vendors.view') && ! $may('domains.view')) {
            return null;
        }

        $list = [];
        $all = ['branch' => $this->branch ? 'this' : 'all'];

        if ($this->types && $number = ($late = $this->bills()->ofStatus('overdue'))->count()) {
            $list[] = ['icon' => 'ri-alarm-warning-line', 'tone' => 'danger', 'title' => self::count($number, 'overdue invoice'), 'note' => 'Past the due date',
                'side' => Money::inr(Bill::outstanding($late)), 'url' => $this->billsUrl($all + ['period' => 'all', 'status' => 'overdue'])];
        }

        foreach ($may('banks.view') ? $this->accounts()->filter->isCard() : [] as $card) {
            $bills = new CardBills($card);

            if ($bills->due > 0) {
                $list[] = ['icon' => 'ri-bank-card-line', 'tone' => 'warn', 'title' => $card->name.' bill', 'note' => 'Bill of '.$bills->bills[0]['date']->format('d M Y'),
                    'side' => Money::inr($bills->due), 'url' => route('banks.tab', [$card, 'bills'])];
            }
        }

        if ($may('proformas.view')) {
            $open = $this->own(Proforma::query())->ofStatus('open')->toBase()->selectRaw('count(*) as number, sum(net) as net')->first();

            if ($open->number) {
                $list[] = ['icon' => 'ri-draft-line', 'tone' => 'info', 'title' => self::count($open->number, 'open proforma'), 'note' => 'Not made into an invoice yet',
                    'side' => Money::inr($open->net), 'url' => route('proformas.index', $all + ['period' => 'all', 'status' => 'open'])];
            }
        }

        return [...$list, ...collect([...$this->renewals(), ...$this->gstReturns(), ...$this->specialDays()])->sortBy('date')
            ->map(fn ($r) => $r + ['side' => self::day($r['date'], $this->today)])->values()->all()];
    }

    /** @return Records<int, Bill>|null */
    public function latestInvoices(): ?Records
    {
        return $this->types ? $this->bills()->withReceived()->with('party')->orderByDesc('invoice_date')->orderByDesc('id')->limit(5)->get() : null;
    }

    /** @return Records<int, Receipt>|null */
    public function latestPayments(): ?Records
    {
        return $this->user->can('payment-receipts.view') ? $this->receipts()->with(['party', 'account:id,uid,name'])->orderByDesc('receipt_date')->orderByDesc('id')->limit(5)->get() : null;
    }

    /** @return list<array<string, mixed>> */
    private function gstReturns(): array
    {
        $opensGst = $this->user->can('gst.view');

        if (! $opensGst && ! $this->user->can('financial-years.view')) {
            return [];
        }

        $list = [];
        $filings = GstFiling::all(['gstin', 'period', 'name']);
        $current = app(CurrentBranch::class)->get($this->user); // years of another branch can't be opened

        foreach ($this->own(FinancialYear::query())->whereHas('branch', fn ($q) => $q->where('is_active', true))->with('branch')->get() as $year) {
            $filed = $filings->where('gstin', $year->branch->gstin);
            $returns = collect(GstCalendar::periods($year))->flatMap(fn ($p) => array_map(fn ($r) => $r + ['label' => $p['label'], 'period' => $p['period']], $p['returns']));

            if ($annual = GstCalendar::annual($year)) {
                $returns->push($annual + ['label' => $year->code, 'period' => $year->code]);
            }

            foreach ($returns->filter(fn ($r) => $r['due']->betweenIncluded($this->today, $this->today->addDays(self::GST_DAYS)) && ! $filed->contains(fn ($f) => $f->period === $r['period'] && $f->name === $r['name'])) as $return) {
                $list[] = ['date' => $return['due'], 'icon' => 'ri-government-line', 'tone' => 'muted', 'title' => $return['name'], 'note' => $return['label'].', '.$year->branch->name, 'url' => match (true) {
                    $opensGst && $year->branch->gstin !== null => route('gst.index', ['branch' => $year->branch->uid]),
                    $this->user->can('financial-years.view') && $year->branch_id === $current?->id => route('admin.financial-years.show', $year),
                    default => null,
                }];
            }
        }

        return $list;
    }

    /** Domains and servers to bill before they renew, also when that day has passed. @return list<array<string, mixed>> */
    private function renewals(): array
    {
        if (! $this->user->can('domains.view')) {
            return [];
        }

        $list = [];

        foreach (Domain::waiting($this->branch) as $domain) {
            // Both on the same day is one reminder.
            foreach (collect($domain->toBill())->groupBy(fn ($day) => $day->format('Y-m-d'), true) as $days) {
                $late = $days->first()->lt($this->today);
                $list[] = ['date' => $days->first(), 'icon' => $days->has('domain') ? 'ri-global-line' : 'ri-server-line', 'tone' => $late ? 'danger' : 'warn', 'url' => route('domains.show', $domain),
                    'title' => Domain::names($days->keys()->all()).($late ? ' renewal passed, not billed' : ' renewal, make the bill'), 'note' => "{$domain->name}, {$domain->party->displayName()}"];
            }
        }

        return $list;
    }

    /** Birthdays, weddings and business anniversaries. @return list<array<string, mixed>> */
    private function specialDays(): array
    {
        $types = array_values(array_filter(['customer', 'vendor'], fn ($t) => $this->user->can("{$t}s.view")));
        $days = ['birth_date' => ['Birthday', 'ri-cake-2-line'], 'wedding_date' => ['Wedding day', 'ri-hearts-line'], 'opening_date' => ['Business anniversary', 'ri-store-2-line']];

        if (! $types) {
            return [];
        }

        $list = [];
        $people = Party::whereIn('type', $types)->when($this->branch, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($this->branch->id)))
            ->where(fn ($q) => collect($days)->keys()->each(fn ($column) => $q->orWhereNotNull($column)))->get();

        foreach ($people as $party) {
            foreach ($days as $column => [$title, $icon]) {
                if (! $party->$column) {
                    continue;
                }

                $next = $party->$column->startOfDay()->setYear($this->today->year);
                $next = $next->lt($this->today) ? $next->addYear() : $next;

                if ($next->lte($this->today->addDays(self::SPECIAL_DAYS)) && $next->year > $party->$column->year) {
                    $list[] = ['date' => $next, 'icon' => $icon, 'tone' => 'muted', 'title' => $title, 'url' => route("{$party->type}s.show", $party),
                        'note' => $column === 'opening_date' || ! $party->name ? $party->displayName() : implode(', ', array_filter([$party->name, $party->company_name]))];
                }
            }
        }

        return $list;
    }

    /** @return Records<int, BankAccount> */
    private function accounts(): Records
    {
        return $this->accounts ??= BankAccount::withBalance()->where('is_active', true)
            ->when($this->branch, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($this->branch->id)))->orderByRaw("type = 'card'")->orderBy('name')->get();
    }

    private function bills(): Builder
    {
        return $this->own(Bill::query())->whereIn('type', $this->types)->whereNull('cancelled_at');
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

    /** Tax and non tax invoices have their own lists: the one with something to show. @param  array<string, string>  $query */
    private function billsUrl(array $query): string
    {
        $tax = in_array(TaxInvoice::DOCUMENT, $this->types, true);
        $status = $query['status'] ?? null;

        if ($tax && count($this->types) === 2) {
            $bills = $this->own(TaxInvoice::query());
            $tax = ($status ? $bills->ofStatus($status) : ($query['period'] === 'all' ? $bills : $this->within($bills, 'invoice_date')))->exists();
        }

        return route(($tax ? TaxInvoice::MODULE : NonTaxInvoice::MODULE).'.index', $query);
    }

    private function expensesUrl(?string $type = null): string
    {
        return route('expenses.index', array_filter(['branch' => $this->branch ? 'this' : 'all', 'type' => $type, 'month' => str_starts_with($this->period->key, '20') ? $this->period->key : 'all']));
    }

    /** @param  array<string, string>  $query */
    public function report(string $route, array $query = []): string
    {
        return route($route, array_filter($query + ['branch' => $this->branch?->uid]));
    }

    private static function count(int|string $number, string $what): string
    {
        return $number.' '.$what.((int) $number === 1 ? '' : 's');
    }

    private static function day(CarbonImmutable $date, CarbonImmutable $today): string
    {
        return match ((int) $today->diffInDays($date)) {
            0 => 'Today', 1 => 'Tomorrow', default => $date->format('d M'),
        };
    }
}

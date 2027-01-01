<?php

namespace App\Support;

use App\Models\FinancialYear;
use App\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The filters above the invoice and receipt lists: search, customer, dates, and the list's own dropdowns.
 * Without dates the list shows the current month, like the expenses. Values that make no sense are ignored,
 * so an old or wrong link still opens the list.
 */
class ListFilters
{
    public readonly ?string $search;

    public readonly ?Party $customer;

    /** A month (2026-12), "fy", "last-fy", "dates" or "all". */
    public readonly string $period;

    public readonly ?CarbonImmutable $from;

    public readonly ?CarbonImmutable $to;

    /** @var array<string, ?string> the chosen option of each dropdown */
    public readonly array $chosen;

    /** @param  array<string, array{label: string, options: array<string, string>}>  $selects  the list's own dropdowns, by name */
    public function __construct(Request $request, private readonly string $dateColumn, public readonly array $selects)
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) && trim($v) !== '' ? trim($v) : null;

        $this->search = $text('q');
        $this->customer = $text('customer') ? Party::withTrashed()->where('type', 'customer')->firstWhere('uid', $text('customer')) : null;

        $chosen = [];
        foreach ($selects as $name => $select) {
            $chosen[$name] = isset($select['options'][$text($name) ?? '']) ? $text($name) : null;
        }
        $this->chosen = $chosen;

        [$this->period, $this->from, $this->to] = $this->dates($text('period'), $text('from'), $text('to'));
    }

    /** @return array{0: string, 1: ?CarbonImmutable, 2: ?CarbonImmutable} */
    private function dates(?string $period, ?string $from, ?string $to): array
    {
        if ($period === 'fy' || $period === 'last-fy') {
            return [$period, ...FinancialYear::boundsFor($period === 'fy' ? today() : today()->subYear())];
        }

        if ($period === 'all') {
            return ['all', null, null];
        }

        $day = fn (?string $v) => $v && CarbonImmutable::hasFormat($v, 'Y-m-d') ? CarbonImmutable::createFromFormat('!Y-m-d', $v) : null;
        [$from, $to] = [$day($from), $day($to)];

        if ($period === 'dates' && ($from || $to)) {
            return ['dates', ...$from && $to && $from->gt($to) ? [$to, $from] : [$from, $to]];
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) $period) ? $period : today()->format('Y-m'));

        return [$month->format('Y-m'), $month, $month->endOfMonth()->startOfDay()];
    }

    /** Search, customer and dates. The list applies its own dropdowns itself. */
    public function apply(Builder $query): Builder
    {
        return $this->within($query->search($this->search))
            ->when($this->customer, fn (Builder $q) => $q->where('party_id', $this->customer->id));
    }

    /** Only the dates, for the sums of everything in them. */
    public function within(Builder $query): Builder
    {
        return $query->when($this->from, fn (Builder $q) => $q->whereDate($this->dateColumn, '>=', $this->from))
            ->when($this->to, fn (Builder $q) => $q->whereDate($this->dateColumn, '<=', $this->to));
    }

    /** Whether anything but the current month is chosen. */
    public function any(): bool
    {
        return $this->query() !== [];
    }

    /** Whether more than the dates is chosen, so records of these dates may be left out. */
    public function narrowed(): bool
    {
        return $this->search !== null || $this->customer !== null || array_filter($this->chosen) !== [];
    }

    public function isCurrentMonth(): bool
    {
        return $this->period === today()->format('Y-m');
    }

    /** "December 2026", or what else is chosen. */
    public function label(): string
    {
        return match ($this->period) {
            'all' => 'All dates',
            'fy', 'last-fy' => 'Financial year '.FinancialYear::codeFor($this->from),
            'dates' => implode(' ', array_filter([$this->from ? $this->from->format('d M Y') : 'Up to', $this->to ? ($this->from ? 'to ' : '').$this->to->format('d M Y') : 'onwards'])),
            default => $this->from->format('F Y'),
        };
    }

    /** What an empty list says. @return array{0: string, 1: string} */
    public function nothing(string $what, string $hint): array
    {
        return match (true) {
            $this->narrowed() => ['Nothing found', 'Try another search, filter or month.'],
            $this->period === 'all' => ["No {$what} yet", $hint],
            $this->from?->format('Y-m') === $this->period => ["No {$what} in ".$this->label(), $hint],
            default => ["No {$what} in these dates", $hint],
        };
    }

    /** What is chosen besides the dates, to write on a report. @return list<string> */
    public function describe(): array
    {
        $chosen = array_filter($this->chosen);

        return array_values(array_filter([
            $this->customer ? 'Customer: '.$this->customer->displayName() : null,
            ...array_map(fn (string $name, string $key) => ucfirst($name).': '.$this->selects[$name]['options'][$key], array_keys($chosen), $chosen),
            $this->search !== null ? "Search: {$this->search}" : null,
        ]));
    }

    /** What a link needs to keep these filters. @return array<string, string> */
    public function query(): array
    {
        return array_filter([
            'q' => $this->search, 'customer' => $this->customer?->uid, 'period' => $this->isCurrentMonth() ? null : $this->period,
            'from' => $this->period === 'dates' ? $this->from?->format('Y-m-d') : null,
            'to' => $this->period === 'dates' ? $this->to?->format('Y-m-d') : null,
            ...$this->chosen,
        ], fn ($v) => $v !== null);
    }

    /** @return array<string, string> */
    public function periods(): array
    {
        $first = CarbonImmutable::today()->startOfMonth();
        $months = array_map(fn (int $i) => $first->subMonths($i), range(0, 11));

        if (! in_array($this->period, ['all', 'fy', 'last-fy', 'dates', ...array_map(fn ($m) => $m->format('Y-m'), $months)], true)) {
            $months[] = $this->from;
        }

        return [
            ...collect($months)->mapWithKeys(fn ($m) => [$m->format('Y-m') => $m->format('F Y')])->all(),
            'fy' => 'This financial year', 'last-fy' => 'Last financial year', 'all' => 'All dates', 'dates' => 'Choose dates',
        ];
    }

    /** Customers with a record in the list, and the chosen one. @param  Builder  $records  the list before filtering */
    public function customers(Builder $records): Collection
    {
        return Party::withTrashed()->where('type', 'customer')
            ->where(fn ($q) => $q->whereIn('id', $records->select('party_id'))->when($this->customer, fn ($w) => $w->orWhere('id', $this->customer->id)))
            ->orderByRaw('coalesce(company_name, name)')->get(['id', 'uid', 'type', 'number', 'name', 'company_name', 'mobile', 'city']);
    }
}

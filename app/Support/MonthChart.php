<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Money by month, for partials/month-chart. */
final class MonthChart
{
    /** key => name. The colours are in app.css and stay with their key. */
    public const SERIES = ['billed' => 'Billed', 'received' => 'Received', 'spent' => 'Spent'];

    /**
     * The six months up to the chosen one, or the months of the chosen year.
     *
     * @param  array<string, array{0: Builder, 1: string, 2: string}|Collection<string, float>>  $sources  key => query, its date and what to add up; or month => amount
     * @param  array<string, string>  $names  other names for some keys
     * @return array{series: array<string, string>, months: list<array{date: CarbonImmutable, values: array<string, float>}>, ticks: list<float>, empty: bool}|null
     */
    public static function make(Period $period, array $sources, array $names = []): ?array
    {
        if (! $sources) {
            return null;
        }

        $last = $period->to->startOfMonth();
        $first = match (true) {
            in_array($period->key, ['fy', 'last-fy'], true) => $period->from,
            $period->key === 'all' => $last->subMonths(11),
            default => $last->subMonths(5),
        };

        // At the start of a financial year there would be only one month to look at.
        if ($period->key === 'fy') {
            $first = $first->min($last->subMonths(5));
        }

        $sums = array_map(fn ($s) => $s instanceof Collection ? $s : $s[0]->whereBetween($s[1], [$first, $last->endOfMonth()])->toBase()
            ->selectRaw("substr({$s[1]}, 1, 7) as month, sum({$s[2]}) as total")->groupByRaw("substr({$s[1]}, 1, 7)")->pluck('total', 'month'), $sources);
        $months = [];

        for ($month = $first; $month->lte($last); $month = $month->addMonth()) {
            $months[] = ['date' => $month, 'values' => array_map(fn ($s) => round((float) ($s[$month->format('Y-m')] ?? 0), 2), $sums)];
        }

        $highest = max(array_map(fn ($m) => max($m['values']), $months));

        return ['series' => array_intersect_key(array_replace(self::SERIES, $names), $sources), 'months' => $months, 'ticks' => self::ticks($highest), 'empty' => $highest <= 0];
    }

    /** 150000 → "₹1.5L", for the side of the chart. */
    public static function short(float $amount): string
    {
        [$by, $unit] = match (true) {
            $amount >= 10000000 => [10000000, 'Cr'],
            $amount >= 100000 => [100000, 'L'],
            $amount >= 1000 => [1000, 'K'],
            default => [1, ''],
        };

        return '₹'.round($amount / $by, 2).$unit;
    }

    /** Round numbers from zero up to at least the highest value. @return list<float> */
    private static function ticks(float $highest): array
    {
        $size = 10 ** floor(log10(max($highest, 1) / 4));
        $step = collect([1, 2, 2.5, 5, 10])->map(fn ($n) => $n * $size)->first(fn ($s) => $s * 4 >= $highest) ?? $size * 10;

        return array_map(fn (int $i) => (float) ($i * $step), range(0, (int) max(1, ceil($highest / $step))));
    }
}

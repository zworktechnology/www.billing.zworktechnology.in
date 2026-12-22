<?php

namespace App\Support;

use App\Models\FinancialYear;
use Carbon\CarbonImmutable;

/**
 * GST return periods of a financial year with their standard due dates.
 * The government sometimes extends a date; those extensions are not known here.
 */
class GstCalendar
{
    /**
     * "period" is the MMYYYY code the GST portal uses. Empty when the year has no GST returns.
     * "after" is there when a return can be filed before the period is over: from the day after this one.
     *
     * @return list<array{label: string, period: string, from: CarbonImmutable, to: CarbonImmutable, returns: list<array{name: string, due: CarbonImmutable, after?: CarbonImmutable}>}>
     */
    public static function periods(FinancialYear $year): array
    {
        if (! $year->files_gst) {
            return [];
        }

        $months = [];
        for ($m = $year->starts_on->startOfMonth(); $m->lte($year->ends_on); $m = $m->addMonth()) {
            $months[] = $m;
        }

        if (! $year->isComposition() && $year->gst_filing === 'monthly') {
            return array_map(fn ($m) => [
                'label' => $m->format('F Y'),
                'period' => $m->format('mY'),
                'from' => $m,
                'to' => $m->endOfMonth()->startOfDay(),
                'returns' => [
                    ['name' => 'GSTR-1', 'due' => self::after($m, 11)],
                    ['name' => 'GSTR-3B', 'due' => self::after($m, 20)],
                ],
            ], $months);
        }

        // Quarters end in June, September, December and March; a late-starting year has a short first one.
        $quarters = collect($months)->groupBy(fn ($m) => $m->year.'-'.$m->quarter)->values();

        return $quarters->map(function ($q) use ($year) {
            $first = $q->first();
            $last = $q->last();

            return [
                'label' => $first->equalTo($last) ? $last->format('F Y') : $first->format('M').' – '.$last->format('M Y'),
                'period' => $last->format('mY'),
                'from' => $first,
                'to' => $last->endOfMonth()->startOfDay(),
                'returns' => $year->isComposition()
                    ? [['name' => 'CMP-08', 'due' => self::after($last, 18)]]
                    : [
                        ...$q->slice(0, -1)->map(fn ($m) => ['name' => 'PMT-06 tax payment, '.$m->format('F'), 'due' => self::after($m, 25), 'after' => $m->endOfMonth()->startOfDay()])->values()->all(),
                        ['name' => 'GSTR-1', 'due' => self::after($last, 13)],
                        ['name' => 'GSTR-3B', 'due' => self::after($last, 22)],
                    ],
            ];
        })->all();
    }

    /** @return array{name: string, due: CarbonImmutable}|null */
    public static function annual(FinancialYear $year): ?array
    {
        if (! $year->files_gst) {
            return null;
        }

        return $year->isComposition()
            ? ['name' => 'GSTR-4', 'due' => CarbonImmutable::create($year->ends_on->year, 6, 30)]
            : ['name' => 'GSTR-9', 'due' => CarbonImmutable::create($year->ends_on->year, 12, 31)];
    }

    private static function after(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->startOfMonth()->addMonth()->setDay($day);
    }
}

<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\GstFiling;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** One GSTIN with all the branches that use it. GST returns are filed for a GSTIN, not for a branch. */
final class GstRegistration
{
    /** @var Collection<int, FinancialYear>|null */
    private ?Collection $years = null;

    /** @param  Collection<int, Branch>  $branches */
    private function __construct(public readonly string $gstin, public readonly Collection $branches) {}

    /** @return Collection<int, self> */
    public static function all(): Collection
    {
        return Branch::whereNotNull('gstin')->whereHas('financialYears', fn ($q) => $q->where('files_gst', true))->orderBy('name')->get()->toBase()
            ->groupBy('gstin')->map(fn ($branches, $gstin) => new self((string) $gstin, $branches))->values();
    }

    public function has(?Branch $branch): bool
    {
        return $branch !== null && $this->branches->contains('id', $branch->id);
    }

    /** What stands for it in an address. */
    public function key(): string
    {
        return $this->branches->first()->uid;
    }

    /** One year for each set of dates, newest first. @return Collection<int, FinancialYear> */
    public function years(): Collection
    {
        return $this->years ??= FinancialYear::whereIn('branch_id', $this->branches->pluck('id'))->where('files_gst', true)->orderByDesc('starts_on')->orderBy('id')->get()->toBase()
            ->unique(fn ($y) => $y->starts_on->format('Y-m-d'))->values();
    }

    /** Periods that have started, newest first. @return Collection<string, array<string, mixed>> by period code, as in GstCalendar with its year */
    public function periods(): Collection
    {
        return $this->years()->flatMap(fn (FinancialYear $year) => array_map(fn ($p) => $p + ['year' => $year], array_reverse(GstCalendar::periods($year))))
            ->filter(fn ($p) => $p['from']->lte(today()))->keyBy('period');
    }

    /** The last finished period while its returns are still due, otherwise the one we are in. */
    public function currentPeriod(): ?string
    {
        $filed = GstFiling::of($this->gstin);

        $waiting = $this->periods()->first(fn ($p) => $p['to']->lt(today())
            && collect($p['returns'])->contains(fn ($r) => $r['due']->gte(today()) && ! $filed->has("{$p['period']} {$r['name']}")));

        return ($waiting ?? $this->periods()->first())['period'] ?? null;
    }

    /**
     * Every return of a year up to today, with whether it was filed.
     *
     * @return list<array{period: string, label: string, returns: list<array{name: string, due: CarbonImmutable, filing: GstFiling|null, status: array{0: string, 1: string}, open: bool}>}>
     */
    public function returns(FinancialYear $year): array
    {
        $filed = GstFiling::of($this->gstin);
        $groups = array_filter(GstCalendar::periods($year), fn ($p) => $p['from']->lte(today()));

        if ($annual = GstCalendar::annual($year)) {
            $groups[] = ['label' => 'Whole year', 'period' => $year->code, 'to' => $year->ends_on, 'returns' => [$annual]];
        }

        return array_values(array_map(fn ($p) => ['period' => $p['period'], 'label' => $p['label'], 'returns' => array_map(function ($r) use ($p, $filed) {
            $filing = $filed->get("{$p['period']} {$r['name']}");
            // The tax of a month inside a quarter is paid before the quarter ends.
            $open = ($r['after'] ?? $p['to'])->lt(today());
            $days = (int) today()->diffInDays($r['due'], false);

            return $r + ['filing' => $filing, 'open' => $open, 'status' => match (true) {
                $filing !== null => ['Filed', 'chip--ok'],
                ! $open => ['Not due yet', 'chip--muted'],
                $days < 0 => ['Not marked as filed', 'chip--danger'],
                $days === 0 => ['Due today', 'chip--warn'],
                default => ["Due in {$days} ".str('day')->plural($days), 'chip--warn'],
            }];
        }, $p['returns'])], $groups));
    }
}

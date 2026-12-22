<?php

namespace App\Support;

use App\Models\FinancialYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The dates a ledger or statement covers, chosen from a dropdown. Without $from it starts at the beginning. */
final class Period
{
    private function __construct(public readonly string $key, public readonly ?CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    /** The default period (this financial year up to today), unless the address names another one or its own dates. */
    public static function fromRequest(Request $request, string $default = 'dates'): self
    {
        $today = CarbonImmutable::today();
        $key = is_string($v = $request->query('period')) ? $v : $default;
        [$from, $to] = [self::day($request->query('from')), self::day($request->query('to'))];

        if ($key === 'dates' && ($from || $to)) {
            $to ??= $today->max($from);

            return $from?->gt($to) ? new self('dates', $to, $from) : new self('dates', $from, $to);
        }

        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $key)) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $key);

            return new self($key, $month, $month->isSameMonth($today) ? $today : $month->endOfMonth()->startOfDay());
        }

        return match ($key) {
            'last-fy' => new self($key, ...FinancialYear::boundsFor($today->subYear())),
            'all' => self::all(),
            default => new self('fy', FinancialYear::boundsFor($today)[0], $today),
        };
    }

    public static function all(): self
    {
        return new self('all', null, CarbonImmutable::today());
    }

    /** Only what happened in these dates. */
    public function within(Builder $query, string $column): Builder
    {
        return $query->when($this->from, fn ($q, $from) => $q->where($column, '>=', $from))->where($column, '<=', $this->to->endOfDay());
    }

    /** A date from the address, or null when it makes no sense. */
    public static function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && CarbonImmutable::hasFormat($value, 'Y-m-d') ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
    }

    public function label(): string
    {
        return ($this->from ? $this->from->format('d M Y').' to ' : 'Up to ').$this->to->format('d M Y');
    }

    /** The same, for the name of a file. */
    public function fileLabel(): string
    {
        return ($this->from ? $this->from->format('d-m-Y').' to ' : 'up to ').$this->to->format('d-m-Y');
    }

    /** What a link needs to show the same dates. @return array<string, string> */
    public function query(): array
    {
        return $this->key === 'dates'
            ? array_filter(['period' => 'dates', 'from' => $this->from?->format('Y-m-d'), 'to' => $this->to->format('Y-m-d')])
            : ['period' => $this->key];
    }

    /** @return array<string, string> */
    public function choices(): array
    {
        $first = CarbonImmutable::today()->startOfMonth();
        $months = collect(range(0, 11))->map(fn (int $i) => $first->subMonths($i));

        if (str_starts_with($this->key, '20') && ! $months->contains(fn ($m) => $m->format('Y-m') === $this->key)) {
            $months->push($this->from);
        }

        return ['fy' => 'This financial year', 'last-fy' => 'Last financial year', 'all' => 'All dates', 'dates' => 'Choose dates']
            + $months->mapWithKeys(fn ($m) => [$m->format('Y-m') => $m->format('F Y')])->all();
    }
}

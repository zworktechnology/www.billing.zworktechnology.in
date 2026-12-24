<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A customer's domain, server or both, which they renew with us every year. Each has its own day and
 * month. From 30 days before that day it has to be billed, until a bill is made for it.
 */
class Domain extends Model
{
    use HasUid;

    public const SERVICES = ['domain' => 'Domain', 'server' => 'Server'];

    /** How many days before the renewal the bill is asked for. */
    public const REMIND_DAYS = 30;

    /** A date corrected by less than this many days is still the same renewal. */
    private const SAME_RENEWAL_DAYS = 60;

    protected $fillable = [
        'party_id', 'name', 'domain_day', 'domain_month', 'domain_from',
        'server_day', 'server_month', 'server_from', 'notes', 'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'domain_day' => 'integer', 'domain_month' => 'integer', 'domain_from' => 'immutable_date',
            'server_day' => 'integer', 'server_month' => 'integer', 'server_from' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(DomainBill::class)->orderByDesc('due_date')->orderByDesc('id');
    }

    /** Loads what nextDue() needs. */
    public function scopeWithBills(Builder $query): void
    {
        $query->with(['bills.proforma:id,uid,number,cancelled_at', 'bills.invoice:id,uid,type,number,cancelled_at']);
    }

    /** Loads the bills with what was paid on them. */
    public function scopeWithPayments(Builder $query): void
    {
        $paid = fn ($q) => $q->withReceived();
        $query->with(['bills.invoice' => $paid, 'bills.proforma.taxInvoices' => $paid, 'bills.proforma.nonTaxInvoices' => $paid]);
    }

    /** The newest bill of each renewal, once when one bill is for both, or when both were marked by hand and are equally paid. @return Collection<int, DomainBill> */
    public function lastBills(): Collection
    {
        return $this->bills->filter->counts()->unique('service')
            ->unique(fn (DomainBill $b) => $b->payable()?->uid ?? $b->bill_number ?? ($b->paid_on ? 'paid' : 'unpaid'))->filter->paymentVisible()->values()->toBase();
    }

    /** Whether a bill for one of its renewals still has to be paid, also an older one. */
    public function hasUnpaidBill(): bool
    {
        return $this->bills->contains(fn (DomainBill $b) => $b->isUnpaid() && $b->paymentVisible());
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)
                ->orWhereHas('party', fn ($p) => $p->where(fn ($n) => $n->where('company_name', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like))));
        }
    }

    /** What this customer renews with us. @return list<string> keys of SERVICES */
    public function services(): array
    {
        return array_values(array_filter(array_keys(self::SERVICES), fn (string $s) => $this->{"{$s}_day"} !== null));
    }

    /** The day in one year. 29 February is the 28th in most years. */
    private function dayIn(int $year, string $service): CarbonImmutable
    {
        $month = CarbonImmutable::create($year, $this->{"{$service}_month"}, 1);

        return $month->setDay(min($this->{"{$service}_day"}, $month->daysInMonth));
    }

    /** The first renewal that is not billed yet. It can be in the past. */
    public function nextDue(string $service): ?CarbonImmutable
    {
        if ($this->{"{$service}_day"} === null) {
            return null;
        }

        $billed = $this->bills->where('service', $service)->filter->counts()->max('due_date')?->addDays(self::SAME_RENEWAL_DAYS);
        $from = $this->{"{$service}_from"};
        $from = $billed && $billed->gt($from) ? $billed : $from;
        $day = $this->dayIn($from->year, $service);

        return $day->lt($from) ? $this->dayIn($from->year + 1, $service) : $day;
    }

    /** Days until the next renewal, below zero when it has passed. */
    public function daysLeft(string $service): ?int
    {
        $due = $this->nextDue($service);

        return $due ? (int) CarbonImmutable::today()->diffInDays($due) : null;
    }

    /** What has to be billed now. @return array<string, CarbonImmutable> service => day, soonest first */
    public function toBill(): array
    {
        if (! $this->is_active) {
            return [];
        }

        return collect($this->services())->filter(fn (string $s) => $this->daysLeft($s) <= self::REMIND_DAYS)
            ->mapWithKeys(fn (string $s) => [$s => $this->nextDue($s)])->sort()->all();
    }

    /** The soonest day of all it has. */
    public function soonest(): ?CarbonImmutable
    {
        return collect($this->services())->map($this->nextDue(...))->min();
    }

    /** Every domain with something to bill now, soonest first. @return Collection<int, self> */
    public static function waiting(?Branch $branch = null): Collection
    {
        return self::where('is_active', true)->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->withBills()->with('party')->get()->toBase()
            ->filter(fn (self $d) => $d->toBill() !== [])->sortBy(fn (self $d) => $d->soonest())->values();
    }

    /** "Domain renewal - example.com (05 Jan 2027 to 04 Jan 2028)" */
    public function particulars(string $service, CarbonImmutable $due): string
    {
        return self::SERVICES[$service]." renewal - {$this->name} ({$due->format('d M Y')} to {$due->addYearNoOverflow()->subDay()->format('d M Y')})";
    }

    /** "Domain", "Server" or "Domain and server" @param  list<string>  $services */
    public static function names(array $services): string
    {
        return ucfirst(strtolower(implode(' and ', array_map(fn (string $s) => self::SERVICES[$s], $services))));
    }
}

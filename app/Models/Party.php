<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * A customer or a vendor. Both hold the same details, told apart by "type".
 * Each is used in one or more branches.
 */
class Party extends Model
{
    use HasFactory, HasUid, SoftDeletes;

    public const CODES = ['customer' => 'CUS', 'vendor' => 'VEN'];

    public const GST_TREATMENTS = [
        'regular' => 'Registered',
        'composition' => 'Registered (composition)',
        'sez' => 'SEZ unit',
        'unregistered' => 'Not registered',
        'overseas' => 'Outside India',
    ];

    /** Treatments that come with a GSTIN. */
    public const WITH_GSTIN = ['regular', 'composition', 'sez'];

    public const PAYMENT_DAYS = [0 => 'Due on receipt', 7 => '7 days', 15 => '15 days', 30 => '30 days', 45 => '45 days', 60 => '60 days', 90 => '90 days'];

    /** What was paid of the old balance. Cancelled receipts don't count. */
    private const OLD_PAID = '(select coalesce(sum(a.amount), 0) from receipt_allocations a join receipts r on r.id = a.receipt_id where a.invoice_id is null and r.party_id = parties.id and r.cancelled_at is null)';

    protected $fillable = [
        'kind', 'name', 'designation', 'mobile', 'whatsapp', 'email', 'birth_date', 'wedding_date',
        'company_name', 'opening_date', 'gst_treatment', 'gstin', 'pan', 'udyam_number', 'website',
        'address', 'city', 'state', 'pincode', 'country',
        'payment_days', 'credit_limit', 'tds_percent', 'old_balance', 'old_balance_date', 'old_balance_branch_id', 'bank_holder', 'bank_name', 'bank_account', 'bank_code', 'upi_id',
        'notes', 'is_active',
    ];

    protected $attributes = ['kind' => 'business', 'gst_treatment' => 'regular', 'country' => 'India', 'payment_days' => 0, 'is_active' => true];

    protected $hidden = ['bank_account'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'wedding_date' => 'immutable_date',
            'opening_date' => 'immutable_date',
            'payment_days' => 'integer',
            'credit_limit' => 'decimal:2',
            'tds_percent' => 'decimal:2',
            'old_balance' => 'decimal:2',
            'old_balance_date' => 'immutable_date',
            'bank_account' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function proformas(): HasMany
    {
        return $this->hasMany(Proforma::class);
    }

    public function taxInvoices(): HasMany
    {
        return $this->hasMany(TaxInvoice::class);
    }

    public function nonTaxInvoices(): HasMany
    {
        return $this->hasMany(NonTaxInvoice::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /** Domains and servers they renew with us every year. */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    /** The branch the old balance is owed to. */
    public function oldBalanceBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'old_balance_branch_id');
    }

    /** Customers who still owe an old balance, in one branch or in any. */
    public function scopeOwingOldBalance(Builder $query, ?Branch $branch = null): void
    {
        $query->withTrashed()->whereNotNull('old_balance')->when($branch, fn ($q) => $q->where('old_balance_branch_id', $branch->id))
            ->whereRaw('round(old_balance - '.self::OLD_PAID.', 2) > 0');
    }

    /** What all customers still owe from before this software. */
    public static function oldBalances(?Branch $branch = null): float
    {
        return round((float) self::owingOldBalance($branch)->sum(DB::raw('old_balance - '.self::OLD_PAID)), 2);
    }

    /**
     * Loads what each customer still owes in all branches: bills_due and old_due.
     *
     * @param  list<string>  $types  the kinds of invoices to count
     */
    public function scopeWithBalance(Builder $query, array $types): void
    {
        $query->select('parties.*')
            ->selectSub(Bill::selectOutstanding()->whereColumn('invoices.party_id', 'parties.id')->whereIn('type', $types)->whereNull('cancelled_at'), 'bills_due')
            ->selectRaw('case when old_balance is null then 0 else old_balance - '.self::OLD_PAID.' end as old_due')
            ->withCasts(['bills_due' => 'float', 'old_due' => 'float']);
    }

    /** The payments made for the old balance, without cancelled receipts. */
    public function oldBalancePayments(): Builder
    {
        return ReceiptAllocation::whereNull('invoice_id')->whereHas('receipt', fn ($q) => $q->where('party_id', $this->id)->whereNull('cancelled_at'));
    }

    /** What is left to pay of the old balance. */
    public function oldBalanceDue(): float
    {
        return $this->old_balance === null ? 0.0 : round((float) $this->old_balance - (float) $this->oldBalancePayments()->sum('amount'), 2);
    }

    /** What was paid for this customer. */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** What was paid to this vendor for clients. */
    public function paidExpenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'vendor_id');
    }

    /** The number the next customer or vendor gets. Call inside a transaction. */
    public static function nextNumber(string $type): int
    {
        return (int) self::withTrashed()->where('type', $type)->lockForUpdate()->max('number') + 1;
    }

    /** CUS-0001 */
    public function code(): string
    {
        return sprintf('%s-%04d', self::CODES[$this->type], $this->number);
    }

    /** The name bills are made out to. */
    public function displayName(): string
    {
        return $this->company_name ?: (string) $this->name;
    }

    /** "Asha Traders" → "AT" */
    public function initials(): string
    {
        return collect(explode(' ', $this->displayName()))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    }

    public function isOverseas(): bool
    {
        return $this->gst_treatment === 'overseas';
    }

    public function whatsappNumber(): ?string
    {
        return $this->whatsapp ?: $this->mobile;
    }

    public function maskedAccount(): ?string
    {
        return $this->bank_account ? '•••• '.substr($this->bank_account, -4) : null;
    }

    public function location(): string
    {
        return collect([$this->city, $this->state, $this->isOverseas() ? $this->country : null])->filter()->implode(', ') ?: '—';
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

            foreach (['name', 'company_name', 'mobile', 'email', 'gstin', 'city'] as $column) {
                $q->orWhere($column, 'like', $like);
            }

            if (preg_match('/^(?:CUS|VEN)-?0*(\d{1,9})$/i', $term, $m)) {
                $q->orWhere('number', (int) $m[1]);
            }
        });
    }
}

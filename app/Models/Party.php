<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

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

    protected $fillable = [
        'kind', 'name', 'designation', 'mobile', 'whatsapp', 'email', 'birth_date', 'wedding_date',
        'company_name', 'opening_date', 'gst_treatment', 'gstin', 'pan', 'udyam_number', 'website',
        'address', 'city', 'state', 'pincode', 'country',
        'payment_days', 'credit_limit', 'tds_percent', 'bank_holder', 'bank_name', 'bank_account', 'bank_code', 'upi_id',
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

<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Money spent. Each expense has a bank entry with the same amount and date, so the account's balance is right. */
class Expense extends Model
{
    use HasUid;

    public const TYPES = [
        'credit_card' => ['label' => 'Credit Card', 'icon' => 'ri-bank-card-line', 'hint' => 'Company card', 'about' => 'Bought with a company credit card. It goes on the card\'s next bill.'],
        'petty_cash' => ['label' => 'Petty Cash', 'icon' => 'ri-wallet-3-line', 'hint' => 'Day-to-day costs', 'about' => 'Regular day-to-day office costs, like tea, travel or stationery.'],
        'salary' => ['label' => 'Salary', 'icon' => 'ri-team-line', 'hint' => 'Staff pay', 'about' => 'Paid to someone who works for you.'],
        'client' => ['label' => 'Client Payments', 'icon' => 'ri-user-star-line', 'hint' => 'Domains, ads', 'about' => 'Paid by you for a client, like their domain or ads.'],
        'personal' => ['label' => 'Personal', 'icon' => 'ri-user-line', 'hint' => 'Home, family', 'about' => 'Your own spending, like home, family or shopping.'],
        'other' => ['label' => 'Other', 'icon' => 'ri-more-line', 'hint' => 'Rent, EB bill', 'about' => 'Bills like rent, EB and internet, and anything else.'],
    ];

    /** The kind of account a type is usually paid from. Any other account can be chosen too. */
    public const ACCOUNT = ['credit_card' => 'card', 'petty_cash' => 'cash'];

    /** Types sorted into categories. Each has its own list. */
    public const CATEGORISED = ['petty_cash', 'personal', 'other'];

    /** Types that never have GST to claim back. */
    public const WITHOUT_GST = ['salary', 'personal'];

    protected $fillable = [
        'bank_account_id', 'expense_category_id', 'party_id', 'vendor_id', 'salary_month', 'expense_date', 'amount', 'gst_amount', 'supplier_gstin',
        'paid_to', 'description', 'method', 'reference', 'notes', 'file', 'file_name',
    ];

    protected function casts(): array
    {
        return ['salary_month' => 'immutable_date', 'expense_date' => 'immutable_date', 'amount' => 'decimal:2', 'gst_amount' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function bankEntry(): BelongsTo
    {
        return $this->belongsTo(BankEntry::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    /** Who a client payment went to, when it is one of the vendors. */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'vendor_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'];
    }

    /** "Tea and snacks", "Salary for Dec 2026" or the client's name. */
    public function subject(): ?string
    {
        return match ($this->type) {
            'salary' => $this->salary_month ? 'Salary for '.$this->salary_month->format('M Y') : null,
            'client' => $this->party?->displayName(),
            default => $this->category?->name,
        };
    }

    public function payee(): ?string
    {
        return $this->paid_to ?? $this->vendor?->displayName();
    }

    /** How it reads in the account's transactions. @return array<string, mixed> */
    public function entryFields(): array
    {
        $about = implode(' · ', array_filter([$this->type === 'salary' ? null : $this->typeLabel(), $this->subject(), $this->description]));

        return [
            'bank_account_id' => $this->bank_account_id, 'branch_id' => $this->branch_id, 'entry_date' => $this->expense_date->format('Y-m-d'),
            'direction' => 'out', 'amount' => $this->amount, 'category' => 'expense', 'person' => $this->payee() === null ? null : Str::limit($this->payee(), 157),
            'method' => $this->method, 'reference' => $this->reference, 'details' => Str::limit($about, 250),
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->where(function (Builder $q) use ($term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

            foreach (['paid_to', 'description', 'reference'] as $column) {
                $q->orWhere($column, 'like', $like);
            }

            $q->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like));

            foreach (['party', 'vendor'] as $who) {
                $q->orWhereHas($who, fn ($p) => $p->withTrashed()->where(fn ($n) => $n->where('company_name', 'like', $like)->orWhere('name', 'like', $like)));
            }

            if (is_numeric($amount = str_replace([',', '₹', ' '], '', $term))) {
                $q->orWhere('amount', $amount);
            }
        });
    }
}

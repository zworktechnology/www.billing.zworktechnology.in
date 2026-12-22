<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Money going into or out of a bank account. A transfer is two of these with the same "transfer" code. */
class BankEntry extends Model
{
    use HasFactory, HasUid;

    public const CATEGORIES = [
        'in' => [
            'customer' => 'Customer payment', 'capital' => 'Owner put money in', 'loan' => 'Loan received', 'refund' => 'Refund received',
            'interest' => 'Interest received', 'other' => 'Other income',
        ],
        'out' => [
            'vendor' => 'Vendor payment', 'salary' => 'Salary', 'rent' => 'Rent', 'utilities' => 'Electricity, phone and internet',
            'software' => 'Software, servers and domains', 'advertising' => 'Advertising', 'travel' => 'Travel', 'tax' => 'GST, TDS and other tax',
            'charges' => 'Bank charges', 'loan' => 'Loan repayment', 'drawings' => 'Owner took money out', 'refund' => 'Refund given', 'other' => 'Other expense',
        ],
    ];

    public const METHODS = ['upi' => 'UPI', 'transfer' => 'NEFT / IMPS / RTGS', 'cheque' => 'Cheque', 'card' => 'Card', 'cash' => 'Cash', 'auto' => 'Auto debit', 'other' => 'Other'];

    protected $fillable = ['bank_account_id', 'branch_id', 'entry_date', 'direction', 'amount', 'category', 'person', 'method', 'reference', 'details'];

    protected function casts(): array
    {
        return ['entry_date' => 'immutable_date', 'amount' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The payment receipt that made this entry. Only cancelling that receipt may remove it. */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /** The expense that made this entry. It is changed in Expenses only. */
    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class);
    }

    /** The other half of a transfer. */
    public function other(): ?self
    {
        return $this->transfer ? self::with('account')->where('transfer', $this->transfer)->whereKeyNot($this->id)->first() : null;
    }

    public function isTransfer(): bool
    {
        return $this->transfer !== null;
    }

    /** Finds the account at the other end of each transfer in a list of one account's entries. */
    public static function loadOtherAccounts(iterable $entries, BankAccount $account): void
    {
        $entries = collect($entries);
        $others = self::with('account:id,uid,name')->whereIn('transfer', $entries->pluck('transfer')->filter())
            ->where('bank_account_id', '!=', $account->id)->get()->keyBy('transfer');
        $entries->each(fn (self $e) => $e->setRelation('otherAccount', $others->get($e->transfer)?->account));
    }

    /** "Transfer to Savings", or who it was with. Needs loadOtherAccounts(). */
    public function title(): string
    {
        return $this->isTransfer()
            ? ($this->direction === 'out' ? 'Transfer to ' : 'Transfer from ').($this->otherAccount?->name ?? 'another account')
            : ($this->person ?: $this->categoryLabel());
    }

    /** "Rent · Office rent", without what the title already says. */
    public function note(): string
    {
        return implode(' · ', array_filter([! $this->isTransfer() && $this->person ? $this->categoryLabel() : null, $this->details]));
    }

    public function categoryLabel(): string
    {
        return $this->isTransfer() ? 'Transfer' : (self::CATEGORIES[$this->direction][$this->category] ?? ucfirst($this->category));
    }

    /**
     * An account's entries with "running": what the entries up to and including each one add up to.
     * Filters added afterwards don't change it.
     */
    public static function statement(BankAccount $account): Builder
    {
        $all = self::where('bank_account_id', $account->id)->select('bank_entries.*')
            ->selectRaw("sum(case when direction = 'in' then amount else -amount end) over (order by entry_date, id) as running");

        return self::query()->fromSub($all, 'bank_entries');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->where(function (Builder $q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where('person', 'like', $like)->orWhere('reference', 'like', $like)->orWhere('details', 'like', $like);

            if (is_numeric($amount = str_replace([',', '₹', ' '], '', $term))) {
                $q->orWhere('amount', $amount);
            }
        });
    }
}

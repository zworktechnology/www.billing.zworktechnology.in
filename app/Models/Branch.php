<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory, HasUid;

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Each branch keeps its own financial years. */
    public function financialYears(): HasMany
    {
        return $this->hasMany(FinancialYear::class);
    }

    public function bankAccounts(): BelongsToMany
    {
        return $this->belongsToMany(BankAccount::class);
    }

    public function bankEntries(): HasMany
    {
        return $this->hasMany(BankEntry::class);
    }

    /** Customers and vendors used in this branch. */
    public function parties(): BelongsToMany
    {
        return $this->belongsToMany(Party::class);
    }

    protected $fillable = ['name', 'code', 'files_gst', 'gstin', 'email', 'phone', 'address', 'city', 'state', 'pincode', 'signature', 'is_active'];

    protected $attributes = ['files_gst' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'files_gst' => 'boolean'];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->where(function (Builder $q) use ($term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $q->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('city', 'like', $like)->orWhere('gstin', 'like', $like);
        });
    }

    public function location(): string
    {
        return collect([$this->city, $this->state])->filter()->implode(', ') ?: '—';
    }
}

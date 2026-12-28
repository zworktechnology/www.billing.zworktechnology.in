<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** "Tea and snacks". Petty cash, personal and "Other" each have their own list, the same for all branches. */
class ExpenseCategory extends Model
{
    use HasUid;

    protected $fillable = ['type', 'name'];

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}

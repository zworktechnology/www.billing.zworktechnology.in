<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** A GST return that was filed on the portal. Returns belong to a GSTIN, which several branches can share. */
class GstFiling extends Model
{
    use HasUid;

    protected $fillable = ['gstin', 'period', 'name', 'filed_on', 'arn', 'tax_paid', 'figures'];

    protected function casts(): array
    {
        return ['filed_on' => 'immutable_date', 'tax_paid' => 'decimal:2', 'figures' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "period name" => filing. */
    public static function of(string $gstin): Collection
    {
        return self::where('gstin', $gstin)->get()->toBase()->keyBy(fn (self $f) => "{$f->period} {$f->name}");
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use App\Support\AmountInWords;
use App\Support\Gstin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * What proforma, tax and non tax invoices have in common. "seller", "buyer" and "payment"
 * are copies taken when it was last saved.
 */
abstract class SalesDocument extends Model
{
    use HasUid, SoftDeletes;

    /** The type of number it gets: a key of FinancialYear::DOCUMENTS. */
    public const DOCUMENT = '';

    /** Its routes, permissions and address. */
    public const MODULE = '';

    /** Its tab in a customer's page. */
    public const TAB = '';

    public const LABEL = '';

    /** The optional second date: column and label. */
    public const DEADLINE = ['', ''];

    public const STATUSES = [];

    protected $hidden = ['payment'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'immutable_date',
            static::DEADLINE[0] => 'immutable_date',
            'with_tax' => 'boolean',
            'interstate' => 'boolean',
            'amount' => 'decimal:2',
            'tax' => 'decimal:2',
            'discount' => 'decimal:2',
            'round_off' => 'decimal:2',
            'net' => 'decimal:2',
            'seller' => 'array',
            'buyer' => 'array',
            'payment' => 'encrypted:array',
            'cancelled_at' => 'datetime',
        ];
    }

    abstract public function items(): HasMany;

    /** A key of STATUSES. */
    abstract public function status(): string;

    /** Only those whose status() is this one. */
    abstract public function scopeOfStatus(Builder $query, string $status): void;

    /** The invoice a proforma was turned into. */
    public function invoice(): ?Invoice
    {
        return null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The next number of this month. Deleted ones still count. Call inside a transaction. */
    public static function nextSequence(FinancialYear $year, string $month): int
    {
        return (int) static::withTrashed()->where('financial_year_id', $year->id)->where('month', $month)->lockForUpdate()->max('sequence') + 1;
    }

    /** IGST when the customer is in another state, an SEZ or abroad; otherwise CGST and SGST. */
    public static function isInterstate(Branch $branch, Party $party): bool
    {
        if (in_array($party->gst_treatment, ['overseas', 'sez'], true)) {
            return true;
        }

        $from = $branch->gstin ? substr($branch->gstin, 0, 2) : Gstin::stateCode((string) $branch->state);
        $to = $party->gstin ? substr($party->gstin, 0, 2) : Gstin::stateCode((string) $party->state);

        return $from !== null && $to !== null && $from !== $to;
    }

    /** Whether GST is charged: always, never, or null when it is chosen on each one. */
    public static function taxed(): ?bool
    {
        return null;
    }

    public function deadline(): ?CarbonImmutable
    {
        return $this->{static::DEADLINE[0]};
    }

    public function total(): float
    {
        return round((float) $this->amount + (float) $this->tax, 2);
    }

    /** @return array<string, float> label => amount */
    public function taxes(): array
    {
        if (! $this->with_tax) {
            return [];
        }

        return $this->interstate ? ['IGST' => (float) $this->tax] : ['CGST' => round($this->tax / 2, 2), 'SGST' => round($this->tax / 2, 2)];
    }

    /** What the customer is asked to pay. */
    public function due(): float
    {
        return (float) $this->net;
    }

    public function netInWords(): string
    {
        return AmountInWords::of((int) $this->net).' Rupees Only';
    }

    /** A code any UPI app can scan, with the amount and invoice number filled in. */
    public function upiQr(): ?string
    {
        if (empty($this->payment['upi_id']) || $this->cancelled_at || ($due = $this->due()) <= 0) {
            return null;
        }

        $link = 'upi://pay?'.http_build_query([
            'pa' => $this->payment['upi_id'], 'pn' => $this->payment['holder'], 'am' => number_format($due, 2, '.', ''), 'cu' => 'INR', 'tn' => $this->number,
        ], '', '&', PHP_QUERY_RFC3986);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 0), new SvgImageBackEnd)))->writeString($link);

        return substr($svg, strpos($svg, '<svg'));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->where('number', 'like', $like)
            ->orWhereHas('party', fn ($p) => $p->withTrashed()->where(fn ($n) => $n->where('company_name', 'like', $like)->orWhere('name', 'like', $like))));
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * A branch's financial year (1 April to 31 March) with its GST settings.
 * Every branch has its own years. When files_gst is off the year has no GST returns and
 * its other GST settings are ignored (but kept, in case filing is switched on again).
 *
 * Bills belong to a year by branch and date: use forDate() with the invoice date,
 * never "the current year", so a March bill entered in April lands correctly.
 */
class FinancialYear extends Model
{
    use HasFactory, HasUid;

    public const SCHEMES = ['regular' => 'Regular', 'composition' => 'Composition'];

    public const FILINGS = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly (QRMP)'];

    /**
     * What gets a number. Each type has its own code (the column "<type>_code") and its own
     * numbers. "codes" are suggested first; after those it is the first letter and a digit.
     */
    public const DOCUMENTS = [
        'proforma' => ['label' => 'Proforma Invoice', 'codes' => ['PI', 'PF']],
        'tax' => ['label' => 'Tax Invoice', 'codes' => ['ZW', 'TI', 'TX']],
        'non_tax' => ['label' => 'Non Tax Invoice', 'codes' => ['NT', 'NI']],
        'receipt' => ['label' => 'Payment Receipt', 'codes' => ['PR', 'RC']],
    ];

    /** Quarterly filing is allowed up to this turnover in the previous year (₹5 crore). */
    public const QUARTERLY_LIMIT = 50000000;

    protected $fillable = [
        'branch_id', 'code', 'starts_on', 'ends_on', 'files_gst', 'gst_scheme', 'gst_filing', 'previous_turnover',
        'e_invoicing', 'lut_arn', 'proforma_code', 'tax_code', 'non_tax_code', 'receipt_code',
    ];

    protected $attributes = ['files_gst' => true];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'files_gst' => 'boolean',
            'previous_turnover' => 'decimal:2',
            'e_invoicing' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** The branch's year that a bill with this date belongs to, or null if it hasn't been added. */
    public static function forDate(Branch $branch, CarbonInterface $date): ?self
    {
        return self::whereBelongsTo($branch)->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();
    }

    public static function current(Branch $branch): ?self
    {
        return self::forDate($branch, today());
    }

    /** First and last day of the financial year this date falls in. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function boundsFor(CarbonInterface $date): array
    {
        $year = $date->month >= 4 ? $date->year : $date->year - 1;

        return [CarbonImmutable::create($year, 4, 1), CarbonImmutable::create($year + 1, 3, 31)];
    }

    /** "2026-27", the way the GST portal writes it. */
    public static function codeFor(CarbonInterface $date): string
    {
        [$start, $end] = self::boundsFor($date);

        return $start->year.'-'.$end->format('y');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** closed | current | upcoming | ended */
    public function status(): string
    {
        return match (true) {
            $this->isClosed() => 'closed',
            today()->lt($this->starts_on) => 'upcoming',
            today()->gt($this->ends_on) => 'ended',
            default => 'current',
        };
    }

    public function isComposition(): bool
    {
        return $this->gst_scheme === 'composition';
    }

    public function filingLabel(): string
    {
        return $this->isComposition() ? 'Quarterly (CMP-08)' : self::FILINGS[$this->gst_filing];
    }

    /** The types that already have numbers in this year, deleted ones included. @return list<string> */
    public function usedDocuments(): array
    {
        return array_values(array_map(fn ($model) => $model::DOCUMENT, array_filter(
            [Proforma::class, TaxInvoice::class, NonTaxInvoice::class, Receipt::class],
            fn ($model) => $model::withoutGlobalScope(SoftDeletingScope::class)->where('financial_year_id', $this->id)->exists(),
        )));
    }

    /** Whether invoices of this year can add GST. Composition dealers and branches without a GSTIN can't. */
    public function chargesGst(): bool
    {
        return $this->files_gst && ! $this->isComposition() && $this->branch->gstin !== null;
    }

    /** The types this year can give out. Tax invoices need GST. @return array<string, string> type => label */
    public function documents(): array
    {
        $labels = array_map(fn ($d) => $d['label'], self::DOCUMENTS);

        return $this->files_gst ? $labels : array_diff_key($labels, ['tax' => 0]);
    }

    /**
     * ZW-2627-1226-001: code, financial year, month and year of the document's date, number.
     * Every type counts from 001 again each month. GST allows 16 characters (Rule 46), which is
     * exactly this with a two-character code, so a month can hold 999 of each type.
     */
    public function documentNumber(string $type, int $number, CarbonInterface $date): string
    {
        return sprintf('%s-%s%s-%s-%03d', $this->{"{$type}_code"} ?: '__', $this->starts_on->format('y'), $this->ends_on->format('y'), $date->format('my'), $number);
    }

    /** The first number of the current month (or of the year's first month, when today is outside the year). */
    public function sampleNumber(string $type): string
    {
        $inYear = today()->betweenIncluded($this->starts_on, $this->ends_on);

        return $this->documentNumber($type, 1, $inYear ? today() : $this->starts_on);
    }

    /** A code for this type that isn't taken. @param  array<string>  $taken */
    public static function freeCode(string $type, array $taken): string
    {
        $letter = self::DOCUMENTS[$type]['codes'][0][0];
        $choices = [...self::DOCUMENTS[$type]['codes'], ...array_map(fn ($n) => $letter.$n, range(1, 9)), ...array_map(fn ($c) => $letter.$c, range('A', 'Z')),
            ...array_merge(...array_map(fn ($a) => array_map(fn ($b) => $a.$b, range('A', 'Z')), range('A', 'Z')))];

        return array_values(array_diff($choices, $taken))[0] ?? '';
    }
}

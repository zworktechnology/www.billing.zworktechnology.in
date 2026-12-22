<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\GstFiling;
use App\Models\NonTaxInvoice;
use App\Models\TaxInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The figures of GSTR-1 and GSTR-3B for one GSTIN and period. Sales come from tax invoices (cancelled ones don't
 * count), credit from expenses with GST filled in. Every tax is split into IGST, CGST and SGST.
 */
final class GstReturn
{
    public const HEADS = ['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'];

    /** key => [table of GSTR-1, name]. */
    public const SECTIONS = [
        'b2b' => ['4A', 'Customers with GSTIN (B2B)'],
        'sez' => ['6B', 'SEZ units'],
        'b2cl' => ['5', 'Without GSTIN, other state, above ₹1 lakh (B2C large)'],
        'export' => ['6A', 'Customers outside India (export)'],
        'b2cs' => ['7', 'All other customers without GSTIN (B2C small)'],
    ];

    /** An invoice to another state above this goes into table 5 by itself. */
    private const LARGE = 100000;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $sales = null;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $purchases = null;

    public function __construct(public readonly GstRegistration $registration, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    /**
     * Tax invoices, oldest first.
     *
     * @return Collection<int, array{invoice: TaxInvoice, section: string, gstin: string|null, name: string, place: string|null, taxable: float, igst: float, cgst: float, sgst: float, tax: float, rates: array<string, array<string, float>>}>
     */
    public function sales(): Collection
    {
        return $this->sales ??= $this->within(TaxInvoice::query(), 'invoice_date')->whereNull('cancelled_at')->with(['items', 'party', 'branch'])->oldestFirst()->get()->toBase()
            ->map(function (TaxInvoice $invoice) {
                $rates = $invoice->items->toBase()->groupBy(fn ($i) => (string) (float) $i->tax_rate)
                    ->map(fn ($items) => ['taxable' => round((float) $items->sum('amount'), 2)] + self::split((float) $items->sum('tax'), $invoice->interstate))->sortKeys()->all();
                $gstin = $invoice->buyer['gstin'] ?? null;

                return [
                    'invoice' => $invoice, 'gstin' => $gstin, 'name' => preg_replace('/^M\/s\. /', '', (string) ($invoice->buyer['name'] ?? $invoice->party->displayName())),
                    'place' => self::place($invoice), 'rates' => $rates,
                    'section' => match (true) {
                        $invoice->party->gst_treatment === 'overseas' => 'export',
                        $invoice->party->gst_treatment === 'sez' => 'sez',
                        $gstin !== null => 'b2b',
                        $invoice->interstate && (float) $invoice->net > self::LARGE => 'b2cl',
                        default => 'b2cs',
                    },
                ] + self::sum($rates);
            });
    }

    /** Expenses with GST in them. @return Collection<int, array<string, mixed>> */
    public function purchases(): Collection
    {
        return $this->purchases ??= $this->within(Expense::query(), 'expense_date')->where('gst_amount', '>', 0)->with(['branch', 'party', 'vendor', 'category'])->orderBy('expense_date')->orderBy('id')->get()->toBase()
            ->map(fn (Expense $e) => ['expense' => $e, 'taxable' => round((float) $e->amount - (float) $e->gst_amount, 2)]
                + self::split((float) $e->gst_amount, substr((string) $e->supplier_gstin, 0, 2) !== substr($this->registration->gstin, 0, 2)));
    }

    /** Sales by table of GSTR-1. @return array<string, array<string, float|int>> */
    public function sections(): array
    {
        return collect(self::SECTIONS)->map(function ($s, $key) {
            $rows = $this->sales()->where('section', $key);

            return ['invoices' => $rows->count()] + self::sum($rows);
        })->all();
    }

    /**
     * Sales by HSN or SAC code, with and without GSTIN apart, as the portal asks.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function hsn(): Collection
    {
        return $this->sales()->flatMap(fn ($row) => $row['invoice']->items->toBase()->map(fn ($item) => [
            'type' => in_array($row['section'], ['b2b', 'sez'], true) ? 'B2B' : 'B2C', 'hsn' => $item->hsn ?: null, 'rate' => (float) $item->tax_rate,
            'service' => ! $item->hsn || str_starts_with($item->hsn, '99'), 'quantity' => (float) $item->quantity, 'taxable' => (float) $item->amount,
        ] + self::split((float) $item->tax, $row['invoice']->interstate)))
            ->groupBy(fn ($i) => "{$i['type']} {$i['hsn']} {$i['rate']}")->sortKeys()->values()
            // Services have no quantity on the portal
            ->map(fn ($items) => ['type' => $items[0]['type'], 'hsn' => $items[0]['hsn'], 'rate' => $items[0]['rate'], 'service' => $items[0]['service'], 'quantity' => $items[0]['service'] ? 0.0 : round((float) $items->sum('quantity'), 2)] + self::sum($items));
    }

    /**
     * The numbers used, one row for each branch and month. A deleted number counts as cancelled.
     *
     * @return list<array{from: string, to: string, total: int, cancelled: int, missing: list<string>}>
     */
    public function documents(): array
    {
        $rows = [];

        foreach ($this->within(TaxInvoice::query(), 'invoice_date')->with('financialYear')->orderBy('sequence')->get()->toBase()->groupBy(fn ($i) => $i->financial_year_id.' '.$i->month)->sortKeysUsing('strnatcmp') as $group) {
            [$first, $last] = [$group->first(), $group->last()];
            $used = $group->pluck('sequence')->map(fn ($n) => (int) $n)->all();
            // Every month starts from 001, so a number before the first one is missing too.
            $missing = array_values(array_diff(range(1, max($used)), $used));
            $number = fn (int $n) => preg_replace('/\d+$/', sprintf('%03d', $n), $first->number);

            $rows[] = [
                'from' => $missing && $missing[0] < $used[0] ? $number(1) : $first->number, 'to' => $last->number,
                'total' => max($used), 'cancelled' => $group->whereNotNull('cancelled_at')->count() + count($missing), 'missing' => array_map($number, $missing),
            ];
        }

        return $rows;
    }

    /** @return array<string, float> GST on sales */
    public function output(): array
    {
        return self::sum($this->sales());
    }

    /** @return array<string, float> GST on purchases */
    public function credit(): array
    {
        return self::sum($this->purchases());
    }

    /**
     * The boxes of table 3.1 of GSTR-3B.
     *
     * @return array<string, array<string, float>>
     */
    public function supplies(): array
    {
        $rates = $this->sales()->flatMap(fn ($row) => collect($row['rates'])->map(fn ($r, $rate) => $r + ['box' => match (true) {
            in_array($row['section'], ['export', 'sez'], true) => 'zero',
            (float) $rate > 0 => 'taxable',
            default => 'nil',
        }])->values());

        return array_map(fn (string $box) => self::sum($rates->where('box', $box)), ['taxable' => 'taxable', 'zero' => 'zero', 'nil' => 'nil']);
    }

    /** Table 3.2: sales to other states without GSTIN. @return Collection<string, array<string, float>> by state */
    public function otherStates(): Collection
    {
        return $this->sales()->filter(fn ($r) => $r['invoice']->interstate && in_array($r['section'], ['b2cl', 'b2cs'], true))->groupBy(fn ($r) => $r['place'] ?? 'State not known')->map(fn ($rows) => self::sum($rows));
    }

    /**
     * What is left to pay after using the credit: first IGST credit, for IGST and then for the others; CGST and SGST
     * credit for their own tax and then for IGST, never for each other. Tax is paid in full rupees.
     *
     * @return array{due: array<string, float>, used: array<string, float>, cash: array<string, float>, left: array<string, float>, total: float}
     */
    public function payment(): array
    {
        $due = array_map(fn ($k) => round($this->output()[$k]), ['igst' => 'igst', 'cgst' => 'cgst', 'sgst' => 'sgst']);
        $credit = array_intersect_key($this->credit(), self::HEADS);
        $cash = $due;
        $use = function (string $from, string $for, ?float $most = null) use (&$cash, &$credit) {
            $n = max(0, min($credit[$from], $cash[$for], $most ?? INF));
            $credit[$from] = round($credit[$from] - $n, 2);
            $cash[$for] = round($cash[$for] - $n, 2);
        };

        $use('igst', 'igst');
        // Where the own credit is too small first, so the least cash is needed
        foreach (['cgst', 'sgst'] as $head) {
            $use('igst', $head, max(0, $cash[$head] - $credit[$head]));
        }
        foreach (['cgst', 'sgst'] as $head) {
            $use('igst', $head);
        }
        foreach (['cgst', 'sgst'] as $head) {
            $use($head, $head);
            $use($head, 'igst');
        }

        $used = [];
        foreach ($due as $head => $amount) {
            $used[$head] = round($amount - $cash[$head], 2);
        }
        $cash = array_map(fn ($n) => (float) round($n), $cash);

        return ['due' => $due, 'used' => $used, 'cash' => $cash, 'left' => $credit, 'total' => array_sum($cash)];
    }

    /** Kept with a filing. @return array<string, float> */
    public function figures(): array
    {
        return ['taxable' => $this->output()['taxable'], 'tax' => $this->output()['tax'], 'credit' => $this->credit()['tax']];
    }

    /**
     * What to look at before filing.
     *
     * @param  iterable<GstFiling>  $filings  of this period
     * @return list<array{title: string, note: string, invoices: Collection<int, TaxInvoice>}>
     */
    public function checks(iterable $filings = []): array
    {
        $checks = [];
        $add = function (string $title, string $note, ?Collection $rows = null) use (&$checks) {
            if ($rows === null || $rows->isNotEmpty()) {
                $checks[] = ['title' => $title, 'note' => $note, 'invoices' => $rows?->pluck('invoice')->values() ?? collect()];
            }
        };

        foreach ($filings as $filing) {
            $keys = $filing->name === 'GSTR-1' ? ['taxable', 'tax'] : ['taxable', 'tax', 'credit'];
            $changed = $filing->figures && collect($keys)->contains(fn ($k) => abs(($filing->figures[$k] ?? 0) - $this->figures()[$k]) >= 0.01);

            if ($changed) {
                $add("The figures changed after {$filing->name} was filed", 'Correct the difference in a later return.');
            }
        }

        $add('GSTIN missing on the invoice', 'The customer is registered for GST. Open the invoice and save it again after adding their GSTIN.',
            $this->sales()->filter(fn ($r) => $r['gstin'] === null && in_array($r['invoice']->party->gst_treatment, ['regular', 'composition', 'sez'], true)));
        $add('State not known', 'Add the state to the customer, then open the invoice and save it again.', $this->sales()->whereNull('place'));
        $add('HSN or SAC code missing', 'Add the code to each line.', $this->sales()->filter(fn ($r) => $r['invoice']->items->contains(fn ($i) => ! $i->hsn)));

        if ($missing = array_merge(...array_column($this->documents(), 'missing') ?: [[]])) {
            $add('Invoice numbers not used', implode(', ', array_slice($missing, 0, 12)).(count($missing) > 12 ? ' and '.(count($missing) - 12).' more' : '').'. They are counted as cancelled in the list of documents. If you made them outside this software, add them to the return yourself.');
        }

        $other = $this->within(NonTaxInvoice::query(), 'invoice_date')->whereNull('cancelled_at');

        if ($count = $other->count()) {
            $add('Non tax invoices are not in these figures', $count.' '.str('invoice')->plural($count).' for '.Money::inr($other->sum('net')).'. Ask your accountant whether they must be reported.');
        }

        return $checks;
    }

    /** @param  iterable<array<string, mixed>>  $rows  @return array{taxable: float, igst: float, cgst: float, sgst: float, tax: float} */
    private static function sum(iterable $rows): array
    {
        $rows = collect($rows);
        $sums = [];

        foreach (['taxable', 'igst', 'cgst', 'sgst'] as $key) {
            $sums[$key] = round((float) $rows->sum($key), 2);
        }

        return $sums + ['tax' => round($sums['igst'] + $sums['cgst'] + $sums['sgst'], 2)];
    }

    /** @return array{igst: float, cgst: float, sgst: float} */
    private static function split(float $tax, bool $interstate): array
    {
        $half = round($tax / 2, 2);

        return $interstate ? ['igst' => round($tax, 2), 'cgst' => 0.0, 'sgst' => 0.0] : ['igst' => 0.0, 'cgst' => $half, 'sgst' => round($tax - $half, 2)];
    }

    /** "33-Tamil Nadu", the way the portal writes it. */
    private static function place(TaxInvoice $invoice): ?string
    {
        if ($invoice->party->gst_treatment === 'overseas') {
            return '96-Other Countries';
        }

        $code = preg_match('/\((\d\d)\)$/', (string) ($invoice->buyer['supply'] ?? ''), $m) ? $m[1] : null;

        return isset(Gstin::STATES[$code]) ? "{$code}-".Gstin::STATES[$code] : null;
    }

    private function within(Builder $query, string $column): Builder
    {
        return $query->whereIn('branch_id', $this->registration->branches->pluck('id'))->whereDate($column, '>=', $this->from)->whereDate($column, '<=', $this->to);
    }
}

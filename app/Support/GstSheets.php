<?php

namespace App\Support;

use DateTimeInterface;

/** GSTR-1 and the purchases as rows for a CSV file. The GSTR-1 ones use the column names of the portal's offline tool. */
final class GstSheets
{
    /** key => name of the file. */
    public const ALL = [
        'sales' => 'All tax invoices', 'purchases' => 'Purchases', 'b2b' => 'b2b,sez,de', 'b2cl' => 'b2cl', 'b2cs' => 'b2cs', 'export' => 'exp',
        'hsn-b2b' => 'hsn(b2b)', 'hsn-b2c' => 'hsn(b2c)', 'documents' => 'docs',
    ];

    public function __construct(private readonly GstReturn $return) {}

    /** @return list<list<string|int|float>> the first row has the column names */
    public function rows(string $sheet): array
    {
        return match ($sheet) {
            'sales' => $this->sales(),
            'purchases' => $this->purchases(),
            'b2b' => $this->invoices(['b2b', 'sez'], ['GSTIN/UIN of Recipient', 'Receiver Name', 'Invoice Number', 'Invoice date', 'Invoice Value', 'Place Of Supply', 'Reverse Charge', 'Applicable % of Tax Rate', 'Invoice Type', 'E-Commerce GSTIN', 'Rate', 'Taxable Value', 'Cess Amount'],
                fn ($r, $i, $rate, $sum) => [$r['gstin'] ?? '', $r['name'], $i->number, self::date($i->invoice_date), (float) $i->net, $r['place'] ?? '', 'N', '', $r['section'] === 'sez' ? ($sum['igst'] > 0 ? 'SEZ supplies with payment' : 'SEZ supplies without payment') : 'Regular B2B', '', $rate, $sum['taxable'], 0]),
            'b2cl' => $this->invoices(['b2cl'], ['Invoice Number', 'Invoice date', 'Invoice Value', 'Place Of Supply', 'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN'],
                fn ($r, $i, $rate, $sum) => [$i->number, self::date($i->invoice_date), (float) $i->net, $r['place'] ?? '', '', $rate, $sum['taxable'], 0, '']),
            'export' => $this->invoices(['export'], ['Export Type', 'Invoice Number', 'Invoice date', 'Invoice Value', 'Port Code', 'Shipping Bill Number', 'Shipping Bill Date', 'Rate', 'Taxable Value', 'Cess Amount'],
                fn ($r, $i, $rate, $sum) => [$sum['igst'] > 0 ? 'WPAY' : 'WOPAY', $i->number, self::date($i->invoice_date), (float) $i->net, '', '', '', $rate, $sum['taxable'], 0]),
            'b2cs' => $this->small(),
            'hsn-b2b' => $this->hsn('B2B'),
            'hsn-b2c' => $this->hsn('B2C'),
            'documents' => [['Nature of Document', 'Sr. No. From', 'Sr. No. To', 'Total Number', 'Cancelled'],
                ...array_map(fn ($d) => ['Invoices for outward supply', $d['from'], $d['to'], $d['total'], $d['cancelled']], $this->return->documents())],
        };
    }

    /** One row for each rate of an invoice. */
    private function invoices(array $sections, array $head, callable $row): array
    {
        $rows = [$head];

        foreach ($this->return->sales()->whereIn('section', $sections) as $sale) {
            foreach ($sale['rates'] as $rate => $sum) {
                $rows[] = $row($sale, $sale['invoice'], (float) $rate, $sum);
            }
        }

        return $rows;
    }

    /** Table 7 has no invoices, only sums by state and rate. */
    private function small(): array
    {
        $sums = [];

        foreach ($this->return->sales()->where('section', 'b2cs') as $sale) {
            foreach ($sale['rates'] as $rate => $sum) {
                $sums[$sale['place'] ?? ''][(string) $rate] = ($sums[$sale['place'] ?? ''][(string) $rate] ?? 0) + $sum['taxable'];
            }
        }

        $rows = [['Type', 'Place Of Supply', 'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN']];
        ksort($sums);

        foreach ($sums as $place => $rates) {
            foreach ($rates as $rate => $taxable) {
                $rows[] = ['OE', $place, '', (float) $rate, round($taxable, 2), 0, ''];
            }
        }

        return $rows;
    }

    private function hsn(string $type): array
    {
        return [['HSN', 'Description', 'UQC', 'Total Quantity', 'Total Value', 'Rate', 'Taxable Value', 'Integrated Tax Amount', 'Central Tax Amount', 'State/UT Tax Amount', 'Cess Amount'],
            ...$this->return->hsn()->where('type', $type)->map(fn ($h) => [$h['hsn'] ?? '', '', $h['service'] ? 'NA' : 'OTH-OTHERS', $h['quantity'], round($h['taxable'] + $h['tax'], 2), $h['rate'], $h['taxable'], $h['igst'], $h['cgst'], $h['sgst'], 0])->values()->all()];
    }

    private function sales(): array
    {
        return [['Invoice', 'Date', 'Customer', 'GSTIN', 'Place of supply', 'GSTR-1 table', 'Taxable value', 'IGST', 'CGST', 'SGST', 'Invoice total'],
            ...$this->return->sales()->map(fn ($r) => [$r['invoice']->number, self::date($r['invoice']->invoice_date), $r['name'], $r['gstin'] ?? '', $r['place'] ?? '', GstReturn::SECTIONS[$r['section']][0], $r['taxable'], $r['igst'], $r['cgst'], $r['sgst'], (float) $r['invoice']->net])->all()];
    }

    private function purchases(): array
    {
        return [['Date', 'Supplier', 'GSTIN', 'Bill number', 'For', 'Taxable value', 'IGST', 'CGST', 'SGST', 'Total'],
            ...$this->return->purchases()->map(fn ($r) => [self::date($r['expense']->expense_date), $r['expense']->payee() ?? '', $r['expense']->supplier_gstin ?? '', $r['expense']->reference ?? '', $r['expense']->subject() ?? $r['expense']->description ?? '', $r['taxable'], $r['igst'], $r['cgst'], $r['sgst'], (float) $r['expense']->amount])->all()];
    }

    private static function date(DateTimeInterface $date): string
    {
        return $date->format('d-M-Y');
    }
}

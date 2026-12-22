<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * The monthly Excel file for the accountant: CREDIT, SALES and PURCHASE, in the layout the company has always used.
 * An .xlsx file is a zip of XML files. Texts are written as texts, so nothing typed by a person can become a formula.
 */
final class GstWorkbook
{
    /** Places in <cellXfs> of styles(). */
    private const TITLE = 1;

    private const ADDRESS = 2;

    private const MONTH = 3;

    private const COUNT = 4;

    private const LABEL = 5;

    private const TOTAL = 6;

    private const HEAD = 7;

    private const TEXT = 8;

    private const DATE = 9;

    private const MONEY = 10;

    private const SALES_HEAD = ['SL.NO.', 'INVOICE.NO.', 'INVOICE DATE', 'CUSTOMER NAME', 'HSN Code', 'GST NO', 'INVOICE VALUE', 'TAXABLE VALUE', 'IGST', 'CGST', 'SGST'];

    private const SALES_WIDTHS = [8, 20.35, 19.5, 43, 15.35, 22, 18.85, 19.85, 13.85, 13.85, 13.85];

    private const PURCHASE_HEAD = ['SL.NO.', 'INVOICE.NO.', 'INVOICE DATE', 'SUPPLIER NAME', 'GST NO', 'INVOICE VALUE', 'TAXABLE VALUE', 'IGST', 'CGST', 'SGST'];

    private const PURCHASE_WIDTHS = [8.17, 20.5, 23.5, 37.67, 21.5, 19.35, 20.35, 14.17, 14.17, 14.17];

    /** @param  string  $label  the period, like "November 2026" */
    public function __construct(private readonly GstReturn $return, private readonly string $label) {}

    /** Makes the file in the temporary folder. The caller deletes it. */
    public function save(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gst');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The Excel file could not be made.');
        }

        foreach ($this->files() as $name => $xml) {
            $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$xml);
        }

        if (! $zip->close()) {
            throw new RuntimeException('The Excel file could not be written.');
        }

        return $path;
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $sheets = [
            // Credit notes are not made in this software, so this sheet is filled in by hand.
            'CREDIT' => $this->sheet('Credit for the month of', self::SALES_HEAD, self::SALES_WIDTHS, [], 18),
            'SALES' => $this->sheet('Sales for the month of', self::SALES_HEAD, self::SALES_WIDTHS, $this->sales(), 26),
            'PURCHASE' => $this->sheet('Purchase for the month of', self::PURCHASE_HEAD, self::PURCHASE_WIDTHS, $this->purchases(), 102),
        ];
        $files = $types = $list = $links = [];
        $n = 0;

        foreach ($sheets as $name => $xml) {
            $n++;
            $files["xl/worksheets/sheet{$n}.xml"] = $xml;
            $types[] = "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $list[] = "<sheet name=\"{$name}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $links[] = "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }

        $rels = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.implode($types).'</Types>',
            '_rels/.rels' => "<Relationships xmlns=\"{$rels}\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            // It opens on SALES
            'xl/workbook.xml' => "<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"{$office}\"><bookViews><workbookView activeTab=\"1\"/></bookViews><sheets>".implode($list).'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$rels}\">".implode($links)."<Relationship Id=\"rId9\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => self::styles(),
        ] + $files;
    }

    /** @return list<list<mixed>> */
    private function sales(): array
    {
        return $this->return->sales()->map(fn ($r) => [
            $r['invoice']->number, $r['invoice']->invoice_date, mb_strtoupper($r['name']),
            $r['invoice']->items->pluck('hsn')->filter()->unique()->implode(', ') ?: '-', $r['gstin'] ?? '-',
            (float) $r['invoice']->net, $r['taxable'], $r['igst'], $r['cgst'], $r['sgst'],
        ])->values()->all();
    }

    /** @return list<list<mixed>> */
    private function purchases(): array
    {
        return $this->return->purchases()->map(fn ($r) => [
            $r['expense']->reference ?? '-', $r['expense']->expense_date, mb_strtoupper($r['expense']->payee() ?? '-'), $r['expense']->supplier_gstin ?? '-',
            (float) $r['expense']->amount, $r['taxable'], $r['igst'], $r['cgst'], $r['sgst'],
        ])->values()->all();
    }

    /**
     * Four rows with the heading and the totals, one with the column names, then the rows. Empty rows follow up to $last.
     *
     * @param  list<string>  $head
     * @param  list<float|int>  $widths
     * @param  list<list<mixed>>  $rows  without the first column, which is the number of the row
     */
    private function sheet(string $what, array $head, array $widths, array $rows, int $last): string
    {
        $columns = count($head);
        $end = chr(64 + $columns);
        $money = $columns - 5; // the last five columns are amounts
        $last = max($last, 5 + count($rows));
        $branch = $this->return->registration->branches->first();
        // One month is a real date, so Excel can work with it. A quarter is a text.
        $month = $this->return->from->isSameMonth($this->return->to) ? $this->return->from : $this->label;

        $lines = [
            1 => [[config('invoice.company').' - GST IN: '.$this->return->registration->gstin, self::TITLE], ...array_fill(0, $columns - 1, [null, self::TITLE])],
            2 => [[Letterhead::seller($branch, true)['address'], self::ADDRESS], ...array_fill(0, $columns - 1, [null, self::ADDRESS])],
            3 => [[$what, self::MONTH], [null, self::MONTH], [null, self::MONTH], [$month, self::MONTH], ...array_fill(0, $columns - 4, [null, self::MONTH])],
            4 => [[count($rows), self::COUNT], ['Total Values', self::LABEL], ...array_fill(0, $money - 2, [null, self::LABEL])],
            5 => array_map(fn ($h) => [$h, self::HEAD], $head),
        ];

        for ($i = $money; $i < $columns; $i++) {
            $letter = chr(65 + $i);
            $lines[4][] = [round((float) array_sum(array_column($rows, $i - 1)), 2), self::TOTAL, "SUM({$letter}6:{$letter}{$last})"];
        }

        for ($n = 6; $n <= $last; $n++) {
            $row = $rows[$n - 6] ?? null;
            $lines[$n] = [[$row ? $n - 5 : null, self::TEXT]];

            for ($i = 1; $i < $columns; $i++) {
                $lines[$n][] = [$row[$i - 1] ?? null, $i === 2 ? self::DATE : ($i >= $money ? self::MONEY : self::TEXT)];
            }
        }

        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$end.$last.'"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"'.(str_starts_with($what, 'Sales') ? ' tabSelected="1"' : '').'/></sheetViews><sheetFormatPr defaultRowHeight="26.25" customHeight="1"/><cols>';

        foreach ($widths as $i => $width) {
            $xml .= '<col min="'.($i + 1).'" max="'.($i + 1)."\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        $xml .= '</cols><sheetData>';

        foreach ($lines as $n => $cells) {
            $xml .= "<row r=\"{$n}\" ht=\"26.25\" customHeight=\"1\">";

            foreach ($cells as $i => $cell) {
                $xml .= self::cell(chr(65 + $i).$n, ...$cell);
            }

            $xml .= '</row>';
        }

        $totalTo = chr(64 + $money);

        return $xml."</sheetData><mergeCells count=\"5\"><mergeCell ref=\"A1:{$end}1\"/><mergeCell ref=\"A2:{$end}2\"/><mergeCell ref=\"A3:C3\"/><mergeCell ref=\"D3:{$end}3\"/><mergeCell ref=\"B4:{$totalTo}4\"/></mergeCells>"
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }

    private static function cell(string $place, mixed $value, int $style, ?string $formula = null): string
    {
        $start = "<c r=\"{$place}\" s=\"{$style}\"";

        return match (true) {
            $value === null => "{$start}/>",
            $value instanceof DateTimeInterface => "{$start}><v>".self::serial($value).'</v></c>',
            is_string($value) => "{$start} t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::text($value).'</t></is></c>',
            default => $start.'>'.($formula ? "<f>{$formula}</f>" : '').'<v>'.json_encode($value).'</v></c>',
        };
    }

    /** XML can't hold control characters. */
    private static function text(string $value): string
    {
        return htmlspecialchars((string) preg_replace('/[^\P{C}\t\n]/u', '', $value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Excel counts days from 30 December 1899. */
    private static function serial(DateTimeInterface $date): int
    {
        return (int) round(CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->diffInDays(CarbonImmutable::parse($date->format('Y-m-d'), 'UTC')));
    }

    private static function styles(): string
    {
        $font = fn (int $size, bool $bold, string $color) => '<font>'.($bold ? '<b/>' : '')."<sz val=\"{$size}\"/><color rgb=\"{$color}\"/><name val=\"Times New Roman\"/><family val=\"1\"/></font>";
        $side = fn (string $name) => "<{$name} style=\"thin\"><color rgb=\"FF000000\"/></{$name}>";
        $style = fn (int $font, int $fill, string $align, int $format = 0) => "<xf numFmtId=\"{$format}\" fontId=\"{$font}\" fillId=\"{$fill}\" borderId=\"1\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\"><alignment horizontal=\"{$align}\" vertical=\"center\"/></xf>";
        $rupees = htmlspecialchars('_ [$₹-4009] * #,##0.00_ ;_ [$₹-4009] * -#,##0.00_ ;_ [$₹-4009] * "-"??_ ;_ @_ ', ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="3"><numFmt numFmtId="164" formatCode="mmmm\ yyyy"/><numFmt numFmtId="165" formatCode="d\ mmmm\ yyyy"/><numFmt numFmtId="166" formatCode="'.$rupees.'"/></numFmts>'
            .'<fonts count="6"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'.$font(14, true, 'FF000000').$font(12, true, 'FF000000').$font(12, true, 'FFFF0000').$font(12, false, 'FFFF0000').$font(12, false, 'FF000000').'</fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFFF00"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>'.$side('left').$side('right').$side('top').$side('bottom').'<diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="11"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .$style(1, 0, 'center').$style(2, 0, 'center').$style(3, 0, 'center', 164).$style(4, 2, 'left').$style(4, 2, 'center').$style(4, 2, 'right', 166)
            .$style(2, 0, 'center').$style(5, 0, 'left').$style(5, 0, 'left', 165).$style(5, 0, 'right', 166)
            .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}

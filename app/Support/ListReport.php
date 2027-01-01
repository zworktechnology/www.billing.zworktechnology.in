<?php

namespace App\Support;

use App\Models\BankEntry;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\SalesDocument;
use App\Models\TaxInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The invoices, receipts or expenses of a month as one A4 report: what reports/list needs to show it.
 * Cancelled ones are listed without their amounts, so every column adds up to its total.
 */
final class ListReport
{
    /**
     * @param  class-string<SalesDocument>  $model
     * @param  Collection<int, SalesDocument>  $documents
     * @return array<string, mixed>
     */
    public static function invoices(string $model, Collection $documents, Branch $branch, bool $everywhere, ListFilters $filters): array
    {
        $bills = is_subclass_of($model, Invoice::class);
        $live = $documents->whereNull('cancelled_at');
        $sum = fn (string $column) => (float) $live->sum(fn ($d) => (float) $d->$column);
        $due = $bills ? $live->sum(fn ($d) => $d->balance()) : 0.0;
        $net = $bills ? 'Total' : 'Net pay';

        $taxes = ['CGST' => 0.0, 'SGST' => 0.0, 'IGST' => 0.0];
        foreach ($live as $document) {
            foreach ($document->taxes() as $name => $amount) {
                $taxes[$name] += $amount;
            }
        }

        // label => [the amount of one, the total]
        $amounts = [
            ...$model::taxed() === false ? [] : ['Before GST' => [fn ($d) => $d->amount, $sum('amount')], 'GST' => [fn ($d) => $d->tax, $sum('tax')]],
            $net => [fn ($d) => $d->net, $sum('net')],
            ...$model::taxed() === false ? ['Received' => [fn ($d) => $d->received(), $live->sum(fn ($d) => $d->received())]] : [],
            ...$bills ? ['Balance' => [fn ($d) => $d->balance(), $due]] : [],
        ];

        return self::paper($model::LABEL.'s', $filters->label(), $branch, $everywhere, [
            $model === TaxInvoice::class && ! $everywhere && $branch->gstin ? 'GSTIN: '.$branch->gstin : null, ...$filters->describe(),
        ], [
            'facts' => [$bills ? 'Invoices' : 'Proformas' => (string) $live->count()] + ($bills ? ['To receive' => Money::inr($due)] : []) + [$net => Money::inr($sum('net'))],
            'columns' => ['Date' => false, 'Number' => false, 'Customer' => false] + array_map(fn () => true, $amounts),
            'rows' => $documents->map(fn ($d) => [
                $d->invoice_date->format('d M Y'),
                [$d->number, self::line([$bills ? $d->projectCode() : null, $model::STATUSES[$d->status()][0], $everywhere ? $d->branch->code : null])],
                [$d->party->displayName(), $model::taxed() ? (string) ($d->buyer['gstin'] ?? '') : ''],
                ...array_map(fn ($a) => $d->cancelled_at ? '—' : Money::inr($a[0]($d)), array_values($amounts)),
            ])->all(),
            'foot' => ['Total', '', '', ...array_map(fn ($a) => Money::inr($a[1]), array_values($amounts))],
            'explain' => self::counted($documents, $live, $bills ? 'invoice' : 'proforma'),
            'sums' => [$model::taxed() === false ? 'Amount' : 'Before GST' => Money::inr($sum('amount'))]
                + array_map(Money::inr(...), array_filter($taxes) + array_filter(['Discount' => -$sum('discount'), 'Round off' => round($sum('round_off'), 2)]))
                + [$net => Money::inr($sum('net'))],
        ]);
    }

    /** @param  Collection<int, Receipt>  $receipts  @return array<string, mixed> */
    public static function receipts(Collection $receipts, Branch $branch, bool $everywhere, ListFilters $filters): array
    {
        $live = $receipts->whereNull('cancelled_at');
        $total = Money::inr(self::sum($live));
        $paid = fn (Receipt $r) => self::line([...$r->allocations->map->label()->all(), $r->advance() > 0 ? 'Advance '.Money::inr($r->advance()) : null], ', ');

        return self::paper('Payment receipts', $filters->label(), $branch, $everywhere, $filters->describe(), [
            'facts' => ['Payments' => (string) $live->count(), 'Received' => $total],
            'columns' => ['Date' => false, 'Number' => false, 'Customer' => false, 'Paid by' => false, 'Paid for' => false, 'Amount' => true],
            'rows' => $receipts->map(fn (Receipt $r) => [
                $r->receipt_date->format('d M Y'),
                [$r->number, self::line([$r->cancelled_at ? 'Cancelled' : null, $everywhere ? $r->branch->code : null])],
                $r->party->displayName(),
                [$r->methodLabel(), (string) ($r->reference ?? $r->account?->name)],
                $r->cancelled_at ? '—' : $paid($r),
                $r->cancelled_at ? '—' : Money::inr($r->amount),
            ])->all(),
            'foot' => ['Total', '', '', '', '', $total],
            'explain' => self::counted($receipts, $live, 'payment'),
            'sums' => self::grouped($live, 'method', BankEntry::METHODS) + ['Received' => $total],
        ]);
    }

    /** @param  Collection<int, Expense>  $expenses  @param  list<?string>  $about  the filters that are open  @return array<string, mixed> */
    public static function expenses(Collection $expenses, string $period, Branch $branch, bool $everywhere, array $about): array
    {
        $total = Money::inr(self::sum($expenses));

        return self::paper('Expenses', $period, $branch, $everywhere, $about, [
            'facts' => ['Expenses' => (string) $expenses->count(), 'Spent' => $total],
            'columns' => ['Date' => false, 'Type' => false, 'For' => false, 'Paid to' => false, 'Paid from' => false, 'Amount' => true],
            'rows' => $expenses->map(function (Expense $e) use ($everywhere) {
                $name = $e->subject() ?? $e->description ?? $e->typeLabel();
                $method = $e->account->isCash() || $e->account->isCard() ? null : (BankEntry::METHODS[$e->method] ?? null);

                return [
                    $e->expense_date->format('d M Y'),
                    [$e->typeLabel(), $everywhere ? $e->branch->code : ''],
                    [$name, $e->description === $name ? '' : (string) $e->description],
                    $e->payee() ?? '—',
                    [$e->account->name, self::line([$method, $e->reference])],
                    Money::inr($e->amount),
                ];
            })->all(),
            'foot' => ['Total', '', '', '', '', $total],
            'explain' => self::counted($expenses, $expenses, 'expense'),
            'sums' => self::grouped($expenses, 'type', array_map(fn ($t) => $t['label'], Expense::TYPES)) + ['Total spent' => $total],
        ]);
    }

    /**
     * What all three have in common.
     *
     * @param  list<?string>  $about  lines below the name of the branch
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function paper(string $title, string $period, Branch $branch, bool $everywhere, array $about, array $fields): array
    {
        $where = $everywhere ? 'All branches' : $branch->name;

        return [
            'title' => $title,
            'period' => $period,
            'where' => $where,
            'fileName' => "{$title} {$period} {$where}",
            'seller' => Letterhead::seller($branch, false),
            'account' => ['Branch', $where, $about],
            'empty' => 'No '.strtolower($title).' in this report.',
        ] + ['facts' => ['Period' => $period] + $fields['facts']] + $fields;
    }

    /** @return array{0: string, 1: string} */
    private static function counted(Collection $all, Collection $live, string $what): array
    {
        $cancelled = $all->count() - $live->count();

        return ['In this report', $live->count().' '.Str::plural($what, $live->count()).'.'.($cancelled ? " {$cancelled} cancelled, listed but not counted." : '')];
    }

    /** A total for each method or type that was used. @param  array<string, string>  $labels  @return array<string, string> */
    private static function grouped(Collection $records, string $by, array $labels): array
    {
        $sums = $records->groupBy($by)->map(fn (Collection $some) => Money::inr(self::sum($some)));

        return collect($labels)->filter(fn ($label, $key) => $sums->has($key))->mapWithKeys(fn ($label, $key) => [$label => $sums[$key]])->all();
    }

    private static function sum(Collection $records): float
    {
        return round((float) $records->sum(fn ($r) => (float) $r->amount), 2);
    }

    /** @param  list<?string>  $parts */
    private static function line(array $parts, string $between = ' · '): string
    {
        return implode($between, array_filter($parts, filled(...)));
    }
}

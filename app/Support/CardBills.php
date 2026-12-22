<?php

namespace App\Support;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;

/**
 * The monthly bills of a credit card, worked out from its entries.
 * With bill day 21, the bill of 21 Dec has everything from 21 Nov to 20 Dec, and what was still unpaid before that.
 * Money paid to the card from its bill date onwards pays that bill first; the rest pays what is not billed yet.
 */
final class CardBills
{
    /** @var list<array{date: CarbonImmutable, from: CarbonImmutable, to: CarbonImmutable, spent: float, before: float, amount: float, paid: float, left: float, latest: bool}> newest first */
    public readonly array $bills;

    /** Everything that is owed today. */
    public readonly float $owed;

    /** What is left to pay of the newest bill. */
    public readonly float $due;

    /** Owed, but not on a bill yet. */
    public readonly float $unbilled;

    /** When the next bill is made. */
    public readonly CarbonImmutable $next;

    /** What can still be spent. Null when the card has no limit entered. */
    public readonly ?float $available;

    public function __construct(public readonly BankAccount $card)
    {
        $days = $card->entries()->toBase()->groupBy('entry_date')->orderBy('entry_date')
            ->selectRaw("entry_date, sum(case when direction = 'out' then amount else 0 end) as spent, sum(case when direction = 'in' then amount else 0 end) as paid")->get()
            ->map(fn ($d) => [substr((string) $d->entry_date, 0, 10), (float) $d->spent, (float) $d->paid]);
        $sum = fn (int $what, ?string $from, ?string $before) => $days->filter(fn ($d) => ($from === null || $d[0] >= $from) && ($before === null || $d[0] < $before))->sum($what);

        $this->next = self::dateFor($card, CarbonImmutable::today());
        $bills = [];

        for ($date = $this->next->subMonth(); $date->gt($card->opening_date); $date = $date->subMonth()) {
            [$start, $end] = [$date->subMonth(), $date->format('Y-m-d')];
            $amount = max(0.0, round($sum(1, null, $end) - $sum(2, null, $end) - (float) $card->opening_balance, 2));
            $paid = min($amount, round($sum(2, $end, null), 2));
            $spent = round($sum(1, $start->format('Y-m-d'), $end), 2);

            $bills[] = [
                'date' => $date, 'from' => $start->max($card->opening_date), 'to' => $date->subDay(),
                'spent' => $spent, 'before' => max(0.0, round($amount - $spent, 2)),
                'amount' => $amount, 'paid' => $paid, 'left' => round($amount - $paid, 2), 'latest' => $bills === [],
            ];
        }

        $this->bills = $bills;
        $this->owed = max(0.0, round($sum(1, null, null) - $sum(2, null, null) - (float) $card->opening_balance, 2));
        $this->due = $bills[0]['left'] ?? 0.0;
        $this->unbilled = max(0.0, round($this->owed - $this->due, 2));
        $this->available = $card->overdraft_limit === null ? null : round((float) $card->overdraft_limit - $this->owed, 2);
    }

    /** The date of the bill that money spent on this day comes on. */
    public static function dateFor(BankAccount $card, CarbonImmutable $day): CarbonImmutable
    {
        $bill = $day->startOfDay()->setDay($card->billDay());

        return $day->day < $card->billDay() ? $bill : $bill->addMonth();
    }

    /** @param  array<string, mixed>  $bill  @return array{0: string, 1: string} label and colour */
    public static function status(array $bill): array
    {
        return match (true) {
            $bill['amount'] <= 0 => ['Nothing to pay', 'muted'],
            $bill['left'] <= 0 => ['Paid', 'ok'],
            ! $bill['latest'] => ['Added to the next bill', 'muted'],
            $bill['paid'] > 0 => ['Part paid', 'warn'],
            default => ['To pay', 'info'],
        };
    }
}

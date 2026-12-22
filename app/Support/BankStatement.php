<?php

namespace App\Support;

use App\Models\BankAccount;
use App\Models\BankEntry;
use Carbon\CarbonImmutable;

/** An account's transactions between two dates, oldest first, with the balance after each. */
class BankStatement
{
    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly float $opening;

    /** @var list<array{entry: BankEntry, in: float, out: float, balance: float}> */
    public readonly array $rows;

    public readonly float $in;

    public readonly float $out;

    public readonly float $closing;

    public function __construct(public readonly BankAccount $account, Period $period)
    {
        // Nothing is known from before the opening date.
        $this->from = $account->opening_date->max($period->from ?? $account->opening_date);
        $this->to = $period->to->max($this->from);

        $before = fn (string $direction) => (float) $account->entries()->whereDate('entry_date', '<', $this->from)->where('direction', $direction)->sum('amount');
        $this->opening = round((float) $account->opening_balance + $before('in') - $before('out'), 2);

        $entries = $account->entries()->whereDate('entry_date', '>=', $this->from)->whereDate('entry_date', '<=', $this->to)->orderBy('entry_date')->orderBy('id')->get();
        BankEntry::loadOtherAccounts($entries, $account);

        $balance = $this->opening;
        $this->rows = $entries->toBase()->map(function (BankEntry $entry) use (&$balance) {
            [$in, $out] = $entry->direction === 'in' ? [(float) $entry->amount, 0.0] : [0.0, (float) $entry->amount];
            $balance = round($balance + $in - $out, 2);

            return ['entry' => $entry, 'in' => $in, 'out' => $out, 'balance' => $balance];
        })->all();

        $this->in = round((float) array_sum(array_column($this->rows, 'in')), 2);
        $this->out = round((float) array_sum(array_column($this->rows, 'out')), 2);
        $this->closing = $balance;
    }

    public function label(): string
    {
        return $this->from->format('d M Y').' to '.$this->to->format('d M Y');
    }
}

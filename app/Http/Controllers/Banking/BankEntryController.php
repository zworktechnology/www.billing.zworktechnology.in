<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Support\CardBills;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Money in, money out, and transfers between two accounts. */
class BankEntryController extends Controller implements HasMiddleware
{
    public const TYPES = ['in' => 'Money in', 'out' => 'Money out', 'transfer' => 'Transfer'];

    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:banks.view'), // saving leads back to the account's page
            new Middleware('permission:bank-entries.create', only: ['create', 'store']),
            new Middleware('permission:bank-entries.update', only: ['edit', 'update']),
            new Middleware('permission:bank-entries.delete', only: ['destroy']),
        ];
    }

    public function create(Request $request): View|RedirectResponse
    {
        $accounts = $this->accounts();

        if ($accounts->isEmpty()) {
            return redirect()->route('home')->with('warning', 'Add a bank account first.');
        }

        $type = array_key_exists((string) $request->query('type'), self::TYPES) ? $request->query('type') : 'in';
        $branch = $this->current->get($request->user());

        // The account the user came from, or the first one of the current branch.
        $account = $accounts->firstWhere('uid', $request->query('account'))
            ?? $accounts->sortBy(fn ($a) => $a->isCash())->first(fn ($a) => ! $a->isCard() && $a->branches->contains($branch)) ?? $accounts->first();
        $to = $type === 'transfer' ? $accounts->firstWhere('uid', $request->query('to')) : null;

        $entry = new BankEntry(['entry_date' => today()]);

        // Paying a card starts with its bill, or everything that is owed when there is no bill to pay
        if ($to?->isCard() && ($card = new CardBills($to))->owed > 0) {
            $entry->fill(['amount' => $card->due ?: $card->owed, 'details' => $card->due ? 'Card bill of '.$card->bills[0]['date']->format('d M Y') : 'Card payment']);
        }

        return $this->form($type, $entry, $account, $to, $this->branchFor($account, $branch));
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $this->type($request);
        $halves = $this->validated($request, $type);

        $entries = DB::transaction(function () use ($halves, $request, $type) {
            $code = $type === 'transfer' ? BankEntry::newUid() : null;

            return array_map(function (array $data) use ($request, $code) {
                $entry = (new BankEntry($data))->forceFill(['transfer' => $code, 'created_by' => $request->user()->id]);
                $entry->save();

                return $entry;
            }, $halves);
        });

        array_map(fn ($e) => $this->record('created', $request, $e), $entries);

        return $this->done($entries, $type === 'transfer' ? 'Transfer saved.' : self::TYPES[$type].' saved.');
    }

    public function edit(BankEntry $entry): View|RedirectResponse
    {
        if ($refused = $this->refuseLinked($entry)) {
            return $refused;
        }

        [$out, $in] = $this->halves($entry);

        if ($year = $this->closedYear(array_filter([$out, $in]))) {
            return redirect()->route('banks.show', $entry->account)->with('warning', "{$year->code} is closed, so this entry can't be changed.");
        }

        return $entry->isTransfer()
            ? $this->form('transfer', $out, $out->account, $in->account, $out->branch)
            : $this->form($entry->direction, $entry, $entry->account, null, $entry->branch);
    }

    public function update(Request $request, BankEntry $entry): RedirectResponse
    {
        if ($refused = $this->refuseLinked($entry)) {
            return $refused;
        }

        $rows = array_values(array_filter($this->halves($entry)));

        if ($year = $this->closedYear($rows)) {
            return redirect()->route('banks.show', $entry->account)->with('warning', "{$year->code} is closed, so this entry can't be changed.");
        }

        $type = $entry->isTransfer() ? 'transfer' : $entry->direction;
        $halves = $this->validated($request, $type, $rows);

        DB::transaction(function () use ($rows, $halves) {
            foreach ($rows as $i => $row) {
                $row->fill($halves[$i])->save();
            }
        });

        foreach ($rows as $row) {
            if ($row->wasChanged()) {
                $this->record('updated', $request, $row, ['fields' => array_values(array_diff(array_keys($row->getChanges()), ['updated_at']))]);
            }
        }

        return $this->done(array_map(fn ($r) => $r->refresh(), $rows), 'Entry updated.');
    }

    public function destroy(Request $request, BankEntry $entry): RedirectResponse
    {
        if ($refused = $this->refuseLinked($entry)) {
            return $refused;
        }

        $account = $entry->account;
        $rows = array_filter($this->halves($entry));

        if ($year = $this->closedYear($rows)) {
            return redirect()->route('banks.show', $account)->with('warning', "{$year->code} is closed, so this entry can't be deleted.");
        }

        DB::transaction(fn () => array_map(fn ($r) => $r->delete(), $rows));
        array_map(fn ($r) => $this->record('deleted', $request, $r), $rows);

        return redirect()->route('banks.show', $account)->with('success', $entry->isTransfer() ? 'Transfer deleted from both accounts.' : 'Entry deleted.');
    }

    /* ---------------------------------------------------------------- */

    /** An entry made by a payment receipt or an expense has to keep matching it. */
    private function refuseLinked(BankEntry $entry): ?RedirectResponse
    {
        $why = match (true) {
            $entry->receipt !== null => "This entry belongs to payment receipt {$entry->receipt->number}. Change or cancel that receipt instead.",
            $entry->expense !== null => 'This entry belongs to an expense. Change or delete it in Expenses.',
            default => null,
        };

        return $why ? redirect()->route('banks.show', $entry->account)->with('warning', $why) : null;
    }

    /** Accounts that can be used, plus those the entry already has. @return Collection<int, BankAccount> */
    private function accounts(array $keep = []): Collection
    {
        return BankAccount::withBalance()->with('branches')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))
            ->orderBy('name')->get();
    }

    private function form(string $type, BankEntry $entry, BankAccount $account, ?BankAccount $to, Branch $branch): View
    {
        $accounts = $this->accounts(array_filter([$account->id, $to?->id]));

        return view('banks.entry', [
            'type' => $type,
            'entry' => $entry,
            'account' => $account,
            'to' => $to,
            'branch' => $branch,
            'accounts' => $accounts,
            'cards' => $type === 'transfer' && ! $entry->exists ? $accounts->filter->isCard()->mapWithKeys(fn ($a) => [$a->id => new CardBills($a)]) : collect(),
            'types' => self::TYPES,
        ]);
    }

    private function type(Request $request): string
    {
        return $request->validate(['type' => ['required', Rule::in(array_keys(self::TYPES))]])['type'];
    }

    /** [out, in] of a transfer; [entry, null] otherwise. @return array{0: BankEntry, 1: ?BankEntry} */
    private function halves(BankEntry $entry): array
    {
        if (! $entry->isTransfer()) {
            return [$entry, null];
        }

        $other = $entry->other() ?? abort(404);

        return $entry->direction === 'out' ? [$entry, $other] : [$other, $entry];
    }

    /** The branch being worked in if it uses this account, otherwise the account's first one. */
    private function branchFor(BankAccount $account, ?Branch $wanted): Branch
    {
        return $account->branches->firstWhere('id', $wanted?->id) ?? $account->branches->first() ?? $wanted;
    }

    /** @param  array<BankEntry>  $rows */
    private function closedYear(array $rows): ?FinancialYear
    {
        foreach ($rows as $row) {
            if (($year = FinancialYear::forDate($row->branch, $row->entry_date))?->isClosed()) {
                return $year;
            }
        }

        return null;
    }

    /**
     * @param  list<BankEntry>  $rows  what is being changed
     * @return list<array<string, mixed>> one set of fields, or two for a transfer (out, then in)
     */
    private function validated(Request $request, string $type, array $rows = []): array
    {
        $transfer = $type === 'transfer';
        $text = fn (string $key) => preg_replace('/\s+/', ' ', trim((string) $request->input($key))) ?: null;

        $request->merge([
            'amount' => str_replace([',', '₹', ' '], '', (string) $request->input('amount')),
            'person' => $transfer ? null : $text('person'),
            'reference' => $text('reference'),
            'details' => $text('details'),
            'method' => $request->input('method') ?: null,
        ]);

        $accounts = $this->accounts(array_map(fn ($r) => $r->bank_account_id, $rows))->keyBy('uid');
        $known = Rule::in($accounts->keys()->all());

        $data = $request->validate([
            'account' => ['required', 'string', $known],
            'to_account' => $transfer ? ['required', 'string', $known, 'different:account'] : ['exclude'],
            'branch' => $transfer ? ['exclude'] : ['required', 'string'],
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999'],
            'category' => $transfer ? ['exclude'] : ['required', Rule::in(array_keys(BankEntry::CATEGORIES[$type]))],
            'person' => ['nullable', 'string', 'max:160'],
            'method' => ['nullable', Rule::in(array_keys(BankEntry::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'details' => ['nullable', 'string', 'max:255'],
        ], [
            'account.*' => 'Choose an account.',
            'to_account.different' => 'Choose two different accounts.',
            'to_account.*' => 'Choose the account the money goes to.',
            'entry_date.before_or_equal' => 'The date can\'t be in the future.',
            'amount.required' => 'Enter the amount.',
            'amount.*' => 'Enter an amount above zero, with at most 2 decimals.',
            'category.*' => 'Choose what this is for.',
        ]);

        $from = $accounts[$data['account']];
        $current = $this->current->get($request->user());
        $shared = ['entry_date' => $data['entry_date'], 'amount' => $data['amount'], 'method' => $data['method'], 'reference' => $data['reference'], 'details' => $data['details'], 'person' => $data['person']];

        if ($transfer) {
            $to = $accounts[$data['to_account']];
            $keep = fn (int $i, BankAccount $a) => ($rows[$i] ?? null)?->bank_account_id === $a->id ? $rows[$i]->branch : $this->branchFor($a, $current);
            $halves = [[$from, $keep(0, $from), 'out', 'transfer'], [$to, $keep(1, $to), 'in', 'transfer']];
        } else {
            $branch = $from->branches->firstWhere('uid', $data['branch']);

            // An entry keeps its branch even if the account has since left it.
            if (! $branch && $rows && $rows[0]->bank_account_id === $from->id && $rows[0]->branch->uid === $data['branch']) {
                $branch = $rows[0]->branch;
            }

            $branch ?? throw ValidationException::withMessages(['branch' => "This branch doesn't use {$from->name}."]);
            $halves = [[$from, $branch, $type, $data['category']]];
        }

        return array_map(function (array $half) use ($shared, $data) {
            [$account, $branch, $direction, $category] = $half;
            $date = CarbonImmutable::parse($data['entry_date']);

            if ($date->lt($account->opening_date)) {
                throw ValidationException::withMessages(['entry_date' => "{$account->name} starts on {$account->opening_date->format('d M Y')}. Earlier money is already in its opening balance."]);
            }

            if (($year = FinancialYear::forDate($branch, $date))?->isClosed()) {
                throw ValidationException::withMessages(['entry_date' => "{$year->code} is closed for {$branch->name}. Choose a later date."]);
            }

            return ['bank_account_id' => $account->id, 'branch_id' => $branch->id, 'direction' => $direction, 'category' => $category] + $shared;
        }, $halves);
    }

    private function record(string $what, Request $request, BankEntry $entry, array $more = []): void
    {
        $this->log->record("bank_entry.{$what}", $request->user(), [
            'account' => $entry->account->uid,
            'direction' => $entry->direction,
            'amount' => (string) $entry->amount,
            'date' => $entry->entry_date->format('Y-m-d'),
        ] + $more);
    }

    /** Back to the account, with its new balance; a warning if it is now lower than it can be. @param  list<BankEntry>  $entries */
    private function done(array $entries, string $message): RedirectResponse
    {
        $account = $entries[0]->account;
        $redirect = redirect()->route('banks.show', $account)->with('success', "{$message} {$account->name} now has ".Money::inr($account->balance()).'.');

        foreach ($entries as $entry) {
            if ($entry->account->floor() !== null && $entry->account->balance() < $entry->account->floor()) {
                return $redirect->with('warning', "{$entry->account->name} is now ".$entry->account->belowFloor().'. Check that every entry is right.');
            }
        }

        return $redirect;
    }
}

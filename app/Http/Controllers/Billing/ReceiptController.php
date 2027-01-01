<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Services\Settlement;
use App\Support\DocumentLink;
use App\Support\Letterhead;
use App\Support\ListFilters;
use App\Support\ListReport;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Payments from customers. Each one also becomes money in on the bank account it was paid into. */
class ReceiptController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current, private readonly Settlement $settlement) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:payment-receipts.view', only: ['index', 'report', 'show']),
            new Middleware('permission:payment-receipts.download', only: ['report']),
            new Middleware('permission:payment-receipts.create', only: ['create', 'store']),
            new Middleware('permission:payment-receipts.update', only: ['edit', 'update']),
            new Middleware('permission:payment-receipts.cancel', only: ['cancel']),
            new Middleware('permission:payment-receipts.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        [$branch, $everywhere, $filters, $here, $found] = $this->listing($request);
        $received = fn () => $here(Receipt::query())->whereNull('cancelled_at');
        $dated = fn () => $filters->within($received());
        $open = fn () => $here(Bill::query())->open();
        $unpaid = $open()->count();
        $old = Party::oldBalances($everywhere ? null : $branch);
        $used = ReceiptAllocation::whereHas('receipt', fn ($q) => $here($q)->whereNull('cancelled_at'))->sum('amount');
        $count = fn (Builder $all) => $filters->within($all)->count();

        return view('receipts.index', [
            'filters' => $filters,
            'customers' => $filters->customers($here(Receipt::query())),
            'sums' => $filters->any() ? ['Received' => (float) $found()->whereNull('cancelled_at')->sum('amount')] : [],
            'branch' => $branch,
            'everywhere' => $everywhere,
            'here' => Receipt::where('branch_id', $branch?->id)->exists(),
            'counts' => ['this' => $count(Receipt::where('branch_id', $branch?->id)), 'all' => $count(Receipt::query())],
            'figures' => [
                $filters->isCurrentMonth() ? 'Received this month' : 'Received' => [Money::inr((float) $dated()->sum('amount')), ($number = $dated()->count()).' '.Str::plural('payment', $number).', '.$filters->label()],
                'To receive' => [Money::inr(round(Bill::outstanding($open()) + $old, 2)), implode(', ', array_filter([$unpaid ? $unpaid.' unpaid '.Str::plural('invoice', $unpaid) : null, $old > 0 ? 'old balance '.Money::inr($old) : null])) ?: 'Everything is paid'],
                'Advance' => [Money::inr(round((float) $received()->sum('amount') - (float) $used, 2)), 'Paid, but not on an invoice yet'],
            ],
            'receipts' => $found()->with(['party', 'branch:id,code,name', 'account:id,name', 'allocations.invoice'])
                ->orderByDesc('receipt_date')->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    /** Everything the list shows with these filters, on one A4 paper to download or print. */
    public function report(Request $request): View|RedirectResponse
    {
        [$branch, $everywhere, $filters, , $found] = $this->listing($request);

        if (! $branch) {
            return redirect()->route('payment-receipts.index')->with('warning', 'Add a branch first.');
        }

        $receipts = $found()->with(['party', 'branch:id,code,name', 'account:id,name', 'allocations.invoice'])->orderBy('receipt_date')->orderBy('id')->get();

        return view('reports.list', ListReport::receipts($receipts, $branch, $everywhere, $filters) + ['back' => route('payment-receipts.index', ['branch' => $everywhere ? 'all' : 'this'] + $filters->query())]);
    }

    /**
     * The branch, whether all branches are shown, the filters, what keeps a query to the branch, and the receipts the filters leave.
     *
     * @return array{0: ?Branch, 1: bool, 2: ListFilters, 3: Closure(Builder): Builder, 4: Closure(): Builder}
     */
    private function listing(Request $request): array
    {
        $branch = $this->current->get($request->user());
        $everywhere = $this->current->listsAll($request, $branch, Receipt::class);
        $filters = new ListFilters($request, 'receipt_date', [
            'status' => ['label' => 'All statuses', 'options' => ['received' => 'Received', 'advance' => 'With advance', 'cancelled' => 'Cancelled']],
            'account' => ['label' => 'All accounts', 'options' => BankAccount::whereIn('id', Receipt::select('bank_account_id'))->orderBy('name')->pluck('name', 'uid')->all()],
            'method' => ['label' => 'All types', 'options' => BankEntry::METHODS],
        ]);
        ['status' => $status, 'account' => $account, 'method' => $method] = $filters->chosen;
        $here = fn (Builder $q) => $q->when(! $everywhere, fn ($w) => $w->where('branch_id', $branch?->id));

        $found = fn () => $filters->apply($here(Receipt::query()))
            ->when($status, fn (Builder $q) => $status === 'cancelled' ? $q->whereNotNull('cancelled_at') : $q->whereNull('cancelled_at'))
            ->when($status === 'advance', fn (Builder $q) => $q->whereRaw('round(amount - (select coalesce(sum(a.amount), 0) from receipt_allocations a where a.receipt_id = receipts.id), 2) > 0'))
            ->when($account, fn (Builder $q) => $q->whereHas('account', fn ($a) => $a->where('uid', $account)))
            ->when($method, fn (Builder $q) => $q->where('method', $method));

        return [$branch, $everywhere, $filters, $here, $found];
    }

    public function show(Receipt $receipt): View
    {
        return view('receipts.show', ['receipt' => $receipt->load(['allocations.invoice', 'party', 'branch', 'account', 'creator:id,name', 'financialYear'])]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $list = redirect()->to(DocumentLink::to('index', Receipt::class));
        $branch = $this->current->get($request->user());

        if (! $branch) {
            return $list->with('warning', 'Add a branch first.');
        }

        $year = FinancialYear::current($branch);

        if (! $year || $year->isClosed()) {
            return $list->with('warning', "{$branch->name} has no open financial year for today. Add ".FinancialYear::codeFor(today()).' first, so receipts can get their number.');
        }

        $accounts = $this->accounts($branch)->get();

        if ($accounts->isEmpty()) {
            return $list->with('warning', "{$branch->name} has no bank account yet. Add one first; cash in hand works too.");
        }

        $customers = $this->customers($branch)->orderByRaw('coalesce(company_name, name)')->get();

        if (($inside = DocumentLink::customer()) && $customers->isEmpty()) {
            return $list->with('warning', $inside->is_active
                ? "{$inside->displayName()} is not in {$branch->name}. Switch to another branch, or add this branch to the customer."
                : "{$inside->displayName()} is inactive and has nothing to pay in {$branch->name}.");
        }

        return view('receipts.form', [
            'receipt' => new Receipt(['receipt_date' => today()]),
            'branch' => $branch,
            'customers' => $customers,
            'accounts' => $accounts,
            'open' => $this->openBills($branch, $customers),
            'chosen' => $inside->uid ?? (string) $request->string('customer'),
            'ticked' => is_string($bill = $request->query('bill')) ? [$bill] : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->current->get($request->user());

        if (! $branch || $request->input('branch') !== $branch->uid) {
            return redirect()->to(DocumentLink::to('create', Receipt::class))->with('warning', 'The branch was switched in another tab, so nothing was saved. Fill in the form again for this branch.');
        }

        [$data, $customer, $account, $year] = $this->validated($request, $branch);
        $date = CarbonImmutable::parse($data['receipt_date']);
        $month = $date->format('my');

        // Two people saving at the same moment could get the same number; the second one tries again.
        $receipt = retry(3, fn () => DB::transaction(function () use ($data, $customer, $account, $year, $branch, $date, $month, $request) {
            $this->settlement->lock($customer->id);
            $sequence = Receipt::nextSequence($year, $month);

            if ($sequence > 999) {
                throw ValidationException::withMessages(['receipt_date' => 'All 999 numbers of '.$date->format('F Y').' are used.']);
            }

            $number = $year->documentNumber(Receipt::DOCUMENT, $sequence, $date);

            $entry = (new BankEntry([
                'bank_account_id' => $account->id, 'branch_id' => $branch->id, 'entry_date' => $data['receipt_date'], 'direction' => 'in',
                'amount' => $data['amount'], 'category' => 'customer', 'person' => Str::limit($customer->displayName(), 157),
                'method' => $data['method'], 'reference' => $data['reference'], 'details' => "Payment receipt {$number}",
            ]))->forceFill(['created_by' => $request->user()->id]);
            $entry->save();

            $receipt = (new Receipt($data + [
                'party_id' => $customer->id,
                'bank_account_id' => $account->id,
                'seller' => Letterhead::seller($branch, $year->chargesGst()),
                'buyer' => Letterhead::buyer($customer),
            ]))->forceFill([
                'branch_id' => $branch->id, 'financial_year_id' => $year->id, 'bank_entry_id' => $entry->id,
                'month' => $month, 'sequence' => $sequence, 'number' => $number, 'created_by' => $request->user()->id,
            ]);
            $receipt->save();
            $this->settlement->payFor($receipt, $this->chosenBills($request));
            $this->settlement->settle($customer, $branch);

            return $receipt;
        }), 50, fn ($e) => $e instanceof UniqueConstraintViolationException);

        $this->log->record('payment_receipt.created', $request->user(), ['number' => $receipt->number, 'amount' => (string) $receipt->amount]);

        $bills = $receipt->allocations()->whereNotNull('invoice_id')->count();
        $used = array_filter([$receipt->allocations()->whereNull('invoice_id')->exists() ? 'the old balance' : null, $bills ? $bills.' '.Str::plural('invoice', $bills) : null]);

        return redirect()->to(DocumentLink::to('show', $receipt))->with('success', "Payment receipt {$receipt->number} created. ".Money::inr($receipt->amount)
            .($used ? ' went to '.implode(' and ', $used).($receipt->advance() > 0 ? ' and '.Money::inr($receipt->advance()).' is kept as advance.' : '.') : ' is kept as advance.'));
    }

    public function edit(Receipt $receipt): View|RedirectResponse
    {
        return $this->refuseChange($receipt) ?? view('receipts.form', [
            'ticked' => $this->paidBills($receipt),
            'receipt' => $receipt,
            'branch' => $receipt->branch,
            'accounts' => $this->accountsFor($receipt->branch, $receipt),
            'open' => $this->billsOf($receipt),
        ]);
    }

    /** The number, customer and branch stay. A new amount or other chosen bills divide it over the bills again; otherwise the bills keep their share. */
    public function update(Request $request, Receipt $receipt): RedirectResponse
    {
        if ($refused = $this->refuseChange($receipt)) {
            return $refused;
        }

        [$data, , $account] = $this->validated($request, $receipt->branch, $receipt);
        $before = (string) $receipt->amount;

        $done = DB::transaction(function () use ($request, $receipt, $data, $account) {
            $this->settlement->lock($receipt->party_id);

            if ($receipt->refresh()->cancelled_at) {
                return false;
            }

            $receipt->fill($data + [
                'bank_account_id' => $account->id,
                'seller' => Letterhead::seller($receipt->branch, $receipt->financialYear->chargesGst()),
                'buyer' => Letterhead::buyer($receipt->party),
            ]);
            $chosen = $this->chosenBills($request);
            $divide = $receipt->isDirty('amount') || ($request->has('bills') && collect($chosen)->sort()->values()->all() !== collect($this->paidBills($receipt))->sort()->values()->all());
            $receipt->save();
            $receipt->bankEntry?->update([
                'bank_account_id' => $account->id, 'entry_date' => $data['receipt_date'], 'amount' => $data['amount'], 'method' => $data['method'],
                'reference' => $data['reference'], 'person' => Str::limit($receipt->party->displayName(), 157),
            ]);

            if ($divide) {
                $receipt->allocations()->delete();
                $this->settlement->payFor($receipt, $chosen);
                $this->settlement->settle($receipt->party, $receipt->branch);
            }

            return true;
        });

        $show = redirect()->to(DocumentLink::to('show', $receipt));

        if (! $done) {
            return $show->with('warning', "{$receipt->number} was cancelled meanwhile, so nothing was changed.");
        }

        $this->log->record('payment_receipt.updated', $request->user(), ['number' => $receipt->number, 'before' => $before, 'amount' => (string) $receipt->amount]);

        return $show->with('success', "{$receipt->number} saved.");
    }

    /** Takes the money off the bills and out of the bank account again. The number stays used. */
    public function cancel(Request $request, Receipt $receipt): RedirectResponse
    {
        $back = redirect()->to(DocumentLink::to('show', $receipt));

        if ($receipt->financialYear->isClosed()) {
            return $back->with('warning', "Financial year {$receipt->financialYear->code} is closed, so {$receipt->number} can't be cancelled.");
        }

        $done = DB::transaction(fn () => $this->undo($receipt));

        if ($done) {
            $this->log->record('payment_receipt.cancelled', $request->user(), ['number' => $receipt->number, 'amount' => (string) $receipt->amount]);
        }

        return $back->with('success', "{$receipt->number} cancelled. Its invoices are to be paid again, and the money is taken out of the bank account.");
    }

    /** Like cancelling, and the receipt also leaves every list. */
    public function destroy(Request $request, Receipt $receipt): RedirectResponse
    {
        if ($receipt->financialYear->isClosed()) {
            return redirect()->to(DocumentLink::to('show', $receipt))->with('warning', "Financial year {$receipt->financialYear->code} is closed, so {$receipt->number} can't be deleted.");
        }

        $undone = DB::transaction(function () use ($receipt) {
            $undone = $this->undo($receipt);
            $receipt->delete();

            return $undone;
        });

        $this->log->record('payment_receipt.deleted', $request->user(), ['number' => $receipt->number, 'amount' => (string) $receipt->amount]);

        return redirect()->to(DocumentLink::month($receipt))->with('success', "{$receipt->number} deleted.".($undone ? ' Its invoices are to be paid again, and the money is taken out of the bank account.' : ''));
    }

    /* ---------------------------------------------------------------- */

    /** Takes the money off the bills and out of the bank. False if that was done before. Call inside a transaction. */
    private function undo(Receipt $receipt): bool
    {
        $this->settlement->lock($receipt->party_id);

        if ($receipt->refresh()->cancelled_at) {
            return false;
        }

        $entry = $receipt->bankEntry;
        $receipt->forceFill(['cancelled_at' => now(), 'bank_entry_id' => null])->save();
        $entry?->delete();
        $this->settlement->settle($receipt->party, $receipt->branch); // advances of other payments fill the gap

        return true;
    }

    /** Why this receipt can't be changed, or null. */
    private function refuseChange(Receipt $receipt): ?RedirectResponse
    {
        $why = match (true) {
            $receipt->cancelled_at !== null => "{$receipt->number} is cancelled, so it can't be changed.",
            $receipt->financialYear->isClosed() => "Financial year {$receipt->financialYear->code} is closed, so {$receipt->number} can't be changed.",
            default => null,
        };

        return $why ? redirect()->to(DocumentLink::to('show', $receipt))->with('warning', $why) : null;
    }

    /** The accounts to choose from. A receipt keeps its own account, even one that is no longer used. */
    private function accountsFor(Branch $branch, ?Receipt $receipt): Collection
    {
        $accounts = $this->accounts($branch)->get();

        return $receipt?->account && ! $accounts->contains($receipt->account) ? $accounts->push($receipt->account) : $accounts;
    }

    /** The bills ticked in the form. None means: the oldest first. @return list<string> */
    private function chosenBills(Request $request): array
    {
        return collect($request->input('bills'))->filter(fn ($uid) => is_string($uid) && $uid !== '')->unique()->values()->all();
    }

    /** What this receipt pays now. @return list<string> */
    private function paidBills(Receipt $receipt): array
    {
        return $receipt->allocations()->with('invoice')->get()->map(fn ($part) => $part->invoice->uid ?? Receipt::OLD_BALANCE)->unique()->values()->all();
    }

    /**
     * What the customer has to pay without this receipt, and what each bill gets from it now.
     *
     * @return array<string, list<array{id: string, number: string, date: string, balance: float, now: float}>> by the customer's uid
     */
    private function billsOf(Receipt $receipt): array
    {
        $parts = $receipt->allocations->groupBy(fn ($part) => (int) $part->invoice_id)->map(fn ($list) => (float) $list->sum('amount'));

        $party = $receipt->party;
        $old = $party->old_balance_branch_id === $receipt->branch_id ? $this->oldBalance($party, $parts[0] ?? 0.0) : [];

        return [$party->uid => [...$old, ...Bill::whereBelongsTo($receipt->party)->whereBelongsTo($receipt->branch)
            ->where(fn ($q) => $q->where(fn ($w) => $w->open())->orWhereIn('id', $parts->keys()))->withReceived()->oldestFirst()->get()
            ->map(fn ($bill) => [
                'id' => $bill->uid, 'number' => $bill->number, 'date' => $bill->invoice_date->format('d M Y'),
                'balance' => round($bill->balance() + ($parts[$bill->id] ?? 0), 2), 'now' => $parts[$bill->id] ?? 0,
            ])->values()->all()]];
    }

    /** Active customers of the branch, plus others who still owe it money. Inside a customer's page, only that customer. */
    private function customers(Branch $branch): Builder
    {
        return Party::where('type', 'customer')->when(DocumentLink::customer(), fn ($q, $inside) => $q->whereKey($inside->id))->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->orWhereIn('id', Bill::whereBelongsTo($branch)->open()->select('party_id'))
            ->orWhereIn('id', Party::owingOldBalance($branch)->select('id')));
    }

    /** Active accounts of the branch, cash included. */
    private function accounts(Branch $branch): Builder
    {
        return BankAccount::where('is_active', true)->where('type', '!=', 'card')->whereHas('branches', fn ($b) => $b->whereKey($branch->id))->orderByRaw("type = 'cash'")->orderBy('name');
    }

    /**
     * What each customer has to pay, the old balance first and then the oldest invoice, for the preview in the form.
     *
     * @return array<string, list<array{id: string, number: string, date: string, balance: float}>> by the customer's uid
     */
    private function openBills(Branch $branch, Collection $customers): array
    {
        $uids = $customers->pluck('uid', 'id');

        $bills = Bill::whereBelongsTo($branch)->whereIn('party_id', $uids->keys())->open()->withReceived()->oldestFirst()->get()
            ->groupBy(fn ($bill) => $uids[$bill->party_id])
            ->map(fn ($bills) => $bills->map(fn ($b) => ['id' => $b->uid, 'number' => $b->number, 'date' => $b->invoice_date->format('d M Y'), 'balance' => $b->balance()])->values()->all())
            ->all();

        foreach ($customers->where('old_balance_branch_id', $branch->id) as $customer) {
            $bills[$customer->uid] = [...$this->oldBalance($customer), ...$bills[$customer->uid] ?? []];
        }

        return array_filter($bills);
    }

    /** The old balance as the first line of what is to pay, or nothing. @return list<array{id: string, number: string, date: string, balance: float, now: float}> */
    private function oldBalance(Party $customer, float $now = 0.0): array
    {
        $due = round($customer->oldBalanceDue() + $now, 2);

        return $due > 0 ? [['id' => Receipt::OLD_BALANCE, 'number' => 'Old balance', 'date' => $customer->old_balance_date->format('d M Y'), 'balance' => $due, 'now' => $now]] : [];
    }

    /** @return array{0: array<string, mixed>, 1: Party, 2: BankAccount, 3: FinancialYear} */
    private function validated(Request $request, Branch $branch, ?Receipt $receipt = null): array
    {
        $scalar = fn (string $key) => is_scalar($v = $request->input($key)) ? trim((string) $v) : '';

        $request->merge([
            'amount' => str_replace([',', '₹', ' '], '', $scalar('amount')),
            'reference' => preg_replace('/\s+/', ' ', $scalar('reference')) ?: null,
            'notes' => $scalar('notes') ?: null,
        ]);

        $customers = $receipt ? collect([$receipt->party->uid => $receipt->party]) : $this->customers($branch)->get()->keyBy('uid');
        $accounts = $this->accountsFor($branch, $receipt)->keyBy('uid');
        $year = null;

        $data = $request->validate([
            'customer' => ['bail', 'required', 'string', Rule::in($customers->keys()->all())],
            'amount' => ['bail', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'account' => ['bail', 'required', 'string', Rule::in($accounts->keys()->all())],
            'receipt_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today', function (string $a, string $value, Closure $fail) use ($branch, $request, $accounts, $receipt, &$year) {
                $date = CarbonImmutable::parse($value);
                $year = FinancialYear::forDate($branch, $date);
                $account = is_string($request->input('account')) ? $accounts->get($request->input('account')) : null;

                match (true) {
                    $receipt && ! $date->isSameMonth($receipt->receipt_date) => $fail("{$receipt->number} is a number of {$receipt->receipt_date->format('F Y')}, so the date has to stay in that month."),
                    ! $year => $fail("{$branch->name} has no financial year for this date."),
                    $year->isClosed() => $fail("Financial year {$year->code} is closed."),
                    $account && $date->lt($account->opening_date) => $fail("{$account->name} starts on {$account->opening_date->format('d M Y')}. Earlier money is already in its opening balance."),
                    default => null,
                };
            }],
            'method' => ['required', Rule::in(array_keys(BankEntry::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'bills' => ['nullable', 'array', 'max:1000'],
        ], [
            'customer.required' => 'Choose the customer.',
            'customer.*' => 'This customer is not available in this branch.',
            'amount.required' => 'Enter the amount.',
            'amount.*' => 'Enter an amount above zero, with at most 2 decimals.',
            'account.*' => 'Choose the account the money came into.',
            'receipt_date.before_or_equal' => 'The date can\'t be in the future.',
            'method.*' => 'Choose how it was paid.',
        ]);

        $account = $accounts[$data['account']];

        if ($account->isCash() && $data['method'] !== 'cash') {
            throw ValidationException::withMessages(['method' => "{$account->name} only takes cash. Choose Cash, or another account."]);
        }

        return [
            ['receipt_date' => $data['receipt_date'], 'amount' => $data['amount'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null],
            $customers[$data['customer']], $account, $year,
        ];
    }
}

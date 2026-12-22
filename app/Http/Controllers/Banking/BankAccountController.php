<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\AuthLog;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Support\BankStatement;
use App\Support\CardBills;
use App\Support\Letterhead;
use App\Support\Period;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BankAccountController extends Controller implements HasMiddleware
{
    public const TABS = ['transactions' => ['Transactions', 'ri-arrow-left-right-line'], 'bills' => ['Bills', 'ri-file-list-3-line'], 'details' => ['Details', 'ri-bank-line'], 'activity' => ['Activity', 'ri-history-line']];

    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:banks.view', only: ['index', 'show', 'statement']),
            new Middleware('permission:banks.create', only: ['create', 'store']),
            new Middleware('permission:banks.update', only: ['edit', 'update']),
            new Middleware('permission:banks.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $branch = $this->current->get($request->user());
        $everywhere = $request->query('branch') === 'all';

        $accounts = BankAccount::withBalance()->with('branches')
            ->when(! $everywhere, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($branch?->id)))
            ->orderByDesc('is_active')->orderBy('name')->get();

        return view('banks.index', [
            'branch' => $branch,
            'everywhere' => $everywhere,
            'accounts' => $accounts,
            'cards' => $accounts->filter->isCard()->mapWithKeys(fn ($a) => [$a->id => new CardBills($a)]),
            'total' => $accounts->sum(fn ($a) => $a->balance()),
            // Moving money between your own accounts is neither income nor spending.
            'month' => $this->month(BankEntry::whereIn('bank_account_id', $accounts->modelKeys())->whereNull('transfer')),
        ]);
    }

    public function show(Request $request, BankAccount $account, string $tab = 'transactions'): View
    {
        abort_if($tab === 'bills' && ! $account->isCard(), 404);
        $filters = $this->filters($request);

        return view('banks.show', [
            'account' => $account->load('branches'),
            'balance' => $account->balance(),
            'month' => $this->month(BankEntry::where('bank_account_id', $account->id)),
            'tab' => $tab,
            'tabs' => $account->isCard() ? self::TABS : array_diff_key(self::TABS, ['bills' => 1]),
            'card' => $account->isCard() ? new CardBills($account) : null,
            'filters' => $filters,
            'entries' => $tab === 'transactions' ? $this->entries($account, $filters) : null,
            'activity' => $tab === 'activity' ? $this->activity($account) : null,
        ]);
    }

    /** The A4 statement, to print or download. */
    public function statement(Request $request, BankAccount $account): View
    {
        $branch = $this->current->get($request->user());
        $period = Period::fromRequest($request);

        return view('banks.statement', [
            'account' => $account,
            'period' => $period,
            'statement' => new BankStatement($account, $period),
            'seller' => Letterhead::seller($account->branches->firstWhere('id', $branch?->id) ?? $account->branches->first() ?? $branch, false),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        return $branch
            ? $this->form(new BankAccount(['opening_date' => today()] + (is_string($type = $request->query('type')) && isset(BankAccount::TYPES[$type]) ? ['type' => $type] : [])), [$branch->uid])
            : redirect()->route('banks.index')->with('warning', 'Add a branch first.');
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $branches] = $this->validated($request);

        $account = DB::transaction(function () use ($data, $branches) {
            $account = BankAccount::create($data);
            $account->branches()->sync($branches);

            return $account;
        });

        $this->log->record('bank.created', $request->user(), ['account' => $account->uid, 'name' => $account->name]);

        return redirect()->route('banks.show', $account)->with('success', "{$account->name} added.");
    }

    public function edit(BankAccount $account): View
    {
        return $this->form($account, $account->branches->pluck('uid')->all());
    }

    public function update(Request $request, BankAccount $account): RedirectResponse
    {
        [$data, $branches] = $this->validated($request, $account);

        $changed = DB::transaction(function () use ($account, $data, $branches) {
            $account->fill($data);
            $changed = array_keys($account->getDirty());
            $account->save();

            return array_filter($account->branches()->sync($branches)) ? [...$changed, 'branches'] : $changed;
        });

        if ($changed) {
            $this->log->record('bank.updated', $request->user(), ['account' => $account->uid, 'name' => $account->name, 'fields' => $changed]);
        }

        return redirect()->route('banks.show', $account)->with('success', "{$account->name} updated.");
    }

    public function destroy(Request $request, BankAccount $account): RedirectResponse
    {
        if ($account->entries()->exists()) {
            return back()->with('warning', "{$account->name} has transactions, so it can't be deleted. Make it inactive instead.");
        }

        $account->delete();
        $this->log->record('bank.deleted', $request->user(), ['account' => $account->uid, 'name' => $account->name]);

        return redirect()->route('banks.index')->with('success', "{$account->name} deleted.");
    }

    /* ---------------------------------------------------------------- */

    /** @return array{in: float, out: float} this month so far */
    private function month($entries): array
    {
        $sums = $entries->whereDate('entry_date', '>=', today()->startOfMonth())->groupBy('direction')->selectRaw('direction, sum(amount) as total')->pluck('total', 'direction');

        return ['in' => (float) ($sums['in'] ?? 0), 'out' => (float) ($sums['out'] ?? 0)];
    }

    /** @return array{q: string, direction: ?string, from: ?string, to: ?string} anything unusable is ignored */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => is_string($v = $request->query($key)) && Carbon::hasFormat($v, 'Y-m-d') ? $v : null;

        return [
            'q' => is_string($q = $request->query('q')) ? trim($q) : '',
            'direction' => in_array($request->query('direction'), ['in', 'out'], true) ? $request->query('direction') : null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    private function entries(BankAccount $account, array $filters): LengthAwarePaginator
    {
        $page = BankEntry::statement($account)->with(['branch:id,name,code', 'receipt', 'expense'])
            ->search($filters['q'])
            ->when($filters['direction'], fn ($q, $v) => $q->where('direction', $v))
            ->when($filters['from'], fn ($q, $v) => $q->whereDate('entry_date', '>=', $v))
            ->when($filters['to'], fn ($q, $v) => $q->whereDate('entry_date', '<=', $v))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        BankEntry::loadOtherAccounts($page->items(), $account);

        return $page;
    }

    private function activity(BankAccount $account): LengthAwarePaginator
    {
        return AuthLog::with('user:id,name')
            ->whereIn('event', ['bank.created', 'bank.updated', 'bank_entry.created', 'bank_entry.updated', 'bank_entry.deleted'])
            ->where('context->account', $account->uid)
            ->latest('id')->paginate(20);
    }

    /** @param  list<string>  $selected  codes of the ticked branches */
    private function form(BankAccount $account, array $selected): View
    {
        return view('banks.form', ['account' => $account, 'branches' => $this->branchChoices($account), 'selected' => $selected]);
    }

    /** Active branches, plus inactive ones the account already has. @return Collection<int, Branch> */
    private function branchChoices(?BankAccount $account): Collection
    {
        $linked = $account?->exists ? $account->branches()->pluck('branches.id') : [];

        return Branch::where('is_active', true)->orWhereIn('id', $linked)->orderBy('name')->get(['id', 'uid', 'name', 'code', 'is_active']);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} the account's fields and its branch ids */
    private function validated(Request $request, ?BankAccount $account = null): array
    {
        $card = $request->input('type') === 'card';
        $bank = $request->input('type') !== 'cash';
        $numbered = $bank && ! $card; // a card number is never stored
        $owes = $card || $request->input('type') === 'overdraft';

        $text = fn (string $key) => preg_replace('/\s+/', ' ', trim((string) $request->input($key))) ?: null;
        $upper = fn (string $key) => strtoupper(preg_replace('/\s+/', '', (string) $request->input($key))) ?: null;
        $amount = fn (string $key) => str_replace([',', '₹', ' '], '', (string) $request->input($key));

        // Fields hidden in the form are emptied, whatever was typed before they were hidden.
        $request->merge([
            'name' => $text('name'),
            'bank_name' => $bank ? $text('bank_name') : null,
            'holder' => $bank ? $text('holder') : null,
            'account_number' => $numbered ? $upper('account_number') : null,
            'ifsc' => $numbered ? $upper('ifsc') : null,
            'bank_branch' => $numbered ? $text('bank_branch') : null,
            'upi_id' => $numbered ? $text('upi_id') : null,
            'upi_number' => $numbered ? (preg_replace('/^(?:91(?=\d{10}$)|0(?=\d{10}$))/', '', preg_replace('/\D+/', '', (string) $request->input('upi_number'))) ?: null) : null,
            'overdraft_limit' => $owes && $amount('overdraft_limit') !== '' ? $amount('overdraft_limit') : null,
            'bill_day' => $card ? $request->input('bill_day') : null,
            'opening_balance' => $amount('opening_balance') === '' ? '0' : $amount('opening_balance'),
            'notes' => trim((string) $request->input('notes')) ?: null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $choices = $this->branchChoices($account)->pluck('id', 'uid');
        $first = $account ? $account->entries()->min('entry_date') : null;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('bank_accounts', 'name')->ignore($account?->id)],
            'type' => ['required', Rule::in(array_keys(BankAccount::TYPES))],
            'bank_name' => [Rule::requiredIf($bank), 'nullable', 'string', 'max:120'],
            'holder' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'regex:/^\d{6,18}$/'],
            'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'upi_id' => ['nullable', 'max:100', 'regex:/^[A-Za-z0-9._-]+@[A-Za-z0-9]+$/'],
            'upi_number' => ['nullable', 'digits:10'],
            'overdraft_limit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999'],
            'bill_day' => [Rule::requiredIf($card), 'nullable', 'integer', 'between:1,28'],
            'opening_balance' => ['required', 'numeric', 'decimal:0,2', $owes ? 'min:-9999999999999' : 'min:0', 'max:9999999999999'],
            'opening_date' => ['required', 'date_format:Y-m-d', 'after:1990-01-01', 'before_or_equal:today', function (string $a, mixed $value, Closure $fail) use ($first) {
                if ($first && $value > substr($first, 0, 10)) {
                    $fail('There is already a transaction on '.Carbon::parse($first)->format('d M Y').', so the opening date can\'t be later than that.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'branches' => ['required', 'array'],
            'branches.*' => ['string', 'distinct', Rule::in($choices->keys()->all())],
        ], [
            'name.required' => 'Give the account a name.',
            'name.unique' => 'Another account already has this name.',
            'bank_name.required' => 'Enter the bank\'s name.',
            'account_number.regex' => 'Check the account number. It has 6 to 18 digits.',
            'ifsc.regex' => 'An IFSC code looks like HDFC0001234.',
            'upi_number.digits' => 'Enter the 10-digit mobile number.',
            'upi_id.regex' => 'A UPI ID looks like name@bank.',
            'bill_day.*' => 'Choose the day your card bill is made.',
            'opening_balance.min' => 'Only an overdraft account or a credit card can start below zero.',
            'opening_date.before_or_equal' => 'The opening date can\'t be in the future.',
            'branches.required' => 'Choose at least one branch.',
            'branches.*.in' => 'One of these branches is not available.',
        ]);

        $branches = $choices->only($data['branches'])->values()->all();
        unset($data['branches']);

        return [$data, $branches];
    }
}

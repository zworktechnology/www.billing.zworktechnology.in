<?php

namespace App\Http\Controllers\Expenses;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialYear;
use App\Models\Party;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Services\ExpenseFiles;
use App\Support\CardBills;
use App\Support\Gstin;
use App\Support\Letterhead;
use App\Support\ListReport;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Expenses of five types. Each one also takes its money out of the account it was paid from. */
class ExpenseController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current, private readonly ExpenseFiles $files) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:expenses.view', only: ['index', 'report', 'show', 'file']),
            new Middleware('permission:expenses.create', only: ['create', 'store']),
            new Middleware('permission:expenses.update', only: ['edit', 'update']),
            new Middleware('permission:expenses.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        ['branch' => $branch, 'everywhere' => $everywhere, 'type' => $type, 'month' => $month, 'bill' => $bill, 'cards' => $cards, 'scope' => $scope, 'found' => $found] = $list = $this->listing($request);

        return view('expenses.index', [
            'branch' => $branch,
            'everywhere' => $everywhere,
            'type' => $type,
            'month' => $month,
            'months' => $this->months($bill ? 'all' : $month),
            'bills' => $list['bills'],
            'cards' => $request->user()->can('banks.view') ? $cards->map(fn ($c) => new CardBills($c))->filter(fn ($c) => $type === 'credit_card' || $bill || $c->due > 0) : collect(),
            'categories' => $list['categories'],
            'category' => $list['category'],
            'sums' => $scope()->groupBy('type')->selectRaw('type, sum(amount) as total, count(*) as number')->get()->keyBy('type'),
            'expenses' => $found()->orderByDesc('expense_date')->orderByDesc('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Everything the list shows with these filters, on one A4 paper to download or print. */
    public function report(Request $request): View|RedirectResponse
    {
        ['branch' => $branch, 'everywhere' => $everywhere, 'type' => $type, 'month' => $month, 'category' => $category, 'search' => $search] = $list = $this->listing($request);

        if (! $branch) {
            return redirect()->route('expenses.index')->with('warning', 'Add a branch first.');
        }

        $about = [$type ? 'Type: '.Expense::TYPES[$type]['label'] : null, $category ? 'Category: '.$category->name : null, $search ? 'Search: '.$search : null];
        $period = ($list['bills'] + $this->months($list['bill'] ? 'all' : $month))[$month];

        return view('reports.list', ListReport::expenses($list['found']()->orderBy('expense_date')->orderBy('id')->get(), $period, $branch, $everywhere, $about) + [
            'back' => route('expenses.index', array_filter(['branch' => $everywhere ? 'all' : 'this', 'type' => $type, 'month' => $month, 'category' => $category?->uid, 'q' => $search])),
        ]);
    }

    /** What the filters in the address choose. "scope" has all types of the month, "found" only what the list shows. @return array<string, mixed> */
    private function listing(Request $request): array
    {
        $branch = $this->current->get($request->user());
        $everywhere = $this->current->listsAll($request, $branch, Expense::class);
        $type = $this->type($request->query('type'));
        $month = $request->query('month');
        $search = is_string($request->query('q')) ? trim($request->query('q')) : null;
        $cards = BankAccount::where('type', 'card')->where('is_active', true)->when(! $everywhere, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($branch?->id)))->orderBy('name')->get();
        $bills = $this->cardBills($cards);
        $bill = is_string($month) && isset($bills[$month]) ? CarbonImmutable::parse($month) : null;
        $month = $bill || $month === 'all' || (is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month)) ? $month : today()->format('Y-m');
        // Only the categories of the chosen type; without one, all lists
        $categories = ExpenseCategory::when($type, fn ($q) => $q->where('type', $type))->orderByRaw("case type when 'petty_cash' then 1 when 'personal' then 2 else 3 end")->orderBy('name')->get();
        $category = $categories->firstWhere('uid', $request->query('category'));
        $first = $bill || $month === 'all' ? null : CarbonImmutable::createFromFormat('!Y-m', $month);

        $scope = fn () => Expense::query()
            ->when(! $everywhere, fn ($q) => $q->where('branch_id', $branch?->id))
            ->when($first, fn ($q) => $q->whereBetween('expense_date', [$first->startOfMonth(), $first->endOfMonth()]))
            // One card bill: what was spent on the cards billed that day
            ->when($bill, fn ($q) => $q->whereBetween('expense_date', [$bill->subMonth(), $bill->subDay()->endOfDay()])
                ->whereIn('bank_account_id', $cards->filter(fn ($c) => $c->billDay() === $bill->day)->modelKeys()));
        $found = fn () => $scope()->with(['branch:id,code,name', 'account:id,uid,name,type', 'category', 'party', 'vendor', 'creator:id,name'])
            ->search($search)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($category, fn ($q) => $q->whereBelongsTo($category, 'category'));

        return compact('branch', 'everywhere', 'type', 'month', 'search', 'cards', 'bills', 'bill', 'categories', 'category', 'scope', 'found');
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        if (! $branch) {
            return redirect()->route('expenses.index')->with('warning', 'Add a branch first.');
        }

        $expense = (new Expense(['expense_date' => today(), 'salary_month' => today()->startOfMonth()]))->forceFill(['type' => $this->type($request->query('type')) ?? 'petty_cash']);

        // From a customer's or vendor's page
        foreach ($expense->type === 'client' ? ['customer' => 'party', 'vendor' => 'vendor'] : [] as $type => $relation) {
            if (is_string($uid = $request->query($type)) && $party = Party::where('type', $type)->firstWhere('uid', $uid)) {
                $expense->setRelation($relation, $party);
            }
        }

        return $this->form($expense, $branch);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(array_keys(Expense::TYPES))]])['type'];
        $branch = $this->current->get($request->user());

        if (! $branch || $request->input('branch') !== $branch->uid) {
            return redirect()->route('expenses.create', ['type' => $type])->with('warning', 'The branch was switched in another tab, so nothing was saved. Fill in the form again for this branch.');
        }

        $expense = (new Expense)->forceFill(['type' => $type, 'branch_id' => $branch->id, 'created_by' => $request->user()->id]);
        $expense->fill($this->validated($request, $expense, $branch));

        $this->withFile($request, $expense, function () use ($expense, $request) {
            $entry = (new BankEntry($expense->entryFields()))->forceFill(['created_by' => $request->user()->id]);
            $entry->save();
            $expense->forceFill(['bank_entry_id' => $entry->id])->save();
        });

        $this->record('created', $request, $expense);

        return $this->done($expense, 'Expense saved.');
    }

    /** The expense as an A4 voucher, to view, print or download. */
    public function show(Expense $expense): View
    {
        return view('expenses.show', [
            'expense' => $expense->load(['branch', 'account', 'category', 'party', 'vendor', 'creator:id,name']),
            'seller' => Letterhead::seller($expense->branch, false),
            'hasFile' => $this->files->path($expense) !== null,
        ]);
    }

    /** With ?type=personal the form of that type opens; the type changes when it is saved. */
    public function edit(Request $request, Expense $expense): View|RedirectResponse
    {
        if ($refused = $this->refuseClosed($expense)) {
            return $refused;
        }

        $this->changeType($expense, $this->type($request->query('type') ?? $request->old('type')));

        return $this->form($expense, $expense->branch);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        if ($refused = $this->refuseClosed($expense)) {
            return $refused;
        }

        $this->changeType($expense, $request->validate(['type' => ['sometimes', 'required', Rule::in(array_keys(Expense::TYPES))]])['type'] ?? null);
        $expense->fill($this->validated($request, $expense, $expense->branch));

        $this->withFile($request, $expense, function () use ($request, $expense) {
            if (! ($changed = array_keys($expense->getDirty()))) {
                return;
            }

            // The names of the new category and client go into the bank entry.
            $expense->unsetRelation('category')->unsetRelation('party')->unsetRelation('vendor')->unsetRelation('account');
            $expense->save();
            $expense->bankEntry->fill($expense->entryFields())->save();
            $this->record('updated', $request, $expense, ['fields' => $changed]);
        });

        return $this->done($expense, 'Expense updated.');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        if ($refused = $this->refuseClosed($expense)) {
            return $refused;
        }

        DB::transaction(function () use ($expense) {
            $entry = $expense->bankEntry;
            $expense->delete();
            $entry->delete();
        });
        $this->files->delete($expense->file);
        $this->record('deleted', $request, $expense);

        return redirect()->route('expenses.index', ['month' => $expense->expense_date->format('Y-m')])->with('success', 'Expense deleted. '.Money::inr($expense->amount)." is back in {$expense->account->name}.");
    }

    /** The uploaded bill, shown in the browser. */
    public function file(Expense $expense): Response
    {
        abort_unless($path = $this->files->path($expense), 404);

        return $this->files->disk()->response($path, $expense->file_name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /* ---------------------------------------------------------------- */

    /** Saves with the uploaded bill, or without the removed one. The old file goes only after everything is saved. */
    private function withFile(Request $request, Expense $expense, Closure $save): void
    {
        $old = $expense->file;

        if ($request->hasFile('file')) {
            $expense->fill($this->files->save($request->file('file')));
        } elseif ($request->boolean('remove_file')) {
            $expense->fill(['file' => null, 'file_name' => null]);
        }

        $new = $expense->file;

        try {
            DB::transaction($save);
        } catch (Throwable $e) {
            $this->files->delete($new === $old ? null : $new);

            throw $e;
        }

        $this->files->delete($new === $old ? null : $old);
    }

    /** Not saved yet. What the new type asks for starts with what is known. */
    private function changeType(Expense $expense, ?string $type): void
    {
        if ($type === null || $type === $expense->type) {
            return;
        }

        $expense->paid_to ??= $expense->vendor?->displayName();
        $expense->forceFill(['type' => $type]);

        if ($type === 'salary') {
            $expense->salary_month ??= $expense->expense_date->startOfMonth();
        }
    }

    private function type(mixed $type): ?string
    {
        return is_string($type) && isset(Expense::TYPES[$type]) ? $type : null;
    }

    /** The next bill of the cards and the 12 before it. @param  Collection<int, BankAccount>  $cards  @return array<string, string> */
    private function cardBills(Collection $cards): array
    {
        return $cards->unique(fn ($c) => $c->billDay())->flatMap(fn ($c) => array_map(fn (int $i) => CardBills::dateFor($c, CarbonImmutable::today())->subMonths($i), range(0, 12)))
            ->sortDesc()->mapWithKeys(fn ($d) => [$d->format('Y-m-d') => ($d->isFuture() ? 'Next bill, ' : 'Bill of ').$d->format('d M Y')])->all();
    }

    /** The last 12 months and the one that is open. @return array<string, string> */
    private function months(string $open): array
    {
        $first = CarbonImmutable::today()->startOfMonth();
        $months = array_map(fn (int $i) => $first->subMonths($i), range(0, 11));

        if ($open !== 'all' && ! in_array($open, array_map(fn ($m) => $m->format('Y-m'), $months), true)) {
            $months[] = CarbonImmutable::createFromFormat('!Y-m', $open);
        }

        return collect($months)->mapWithKeys(fn ($m) => [$m->format('Y-m') => $m->format('F Y')])->all() + ['all' => 'All months'];
    }

    private function form(Expense $expense, Branch $branch): View
    {
        $accounts = $this->accounts($branch, $expense);
        // Start with the account this type was last paid from, or else the kind it is usually paid from
        $usual = $expense->exists ? null : (Expense::whereBelongsTo($branch)->where('type', $expense->type)->whereIn('bank_account_id', $accounts->modelKeys())->latest('id')->value('bank_account_id')
            ?? $accounts->firstWhere('type', Expense::ACCOUNT[$expense->type] ?? null)?->id);

        return view('expenses.form', [
            'usual' => $usual,
            'expense' => $expense,
            'branch' => $branch,
            'type' => $expense->type,
            'accounts' => $accounts,
            'categories' => in_array($expense->type, Expense::CATEGORISED, true) ? ExpenseCategory::where('type', $expense->type)->orderBy('name')->get() : null,
            'customers' => $expense->type === 'client' ? $this->parties('customer', $branch, $expense)->orderByRaw('coalesce(company_name, name)')->get() : null,
            'vendors' => $expense->type === 'client' ? $this->parties('vendor', $branch, $expense)->orderByRaw('coalesce(company_name, name)')->get() : null,
            'months' => $this->salaryMonths($expense),
            'gst' => self::hasGst($expense, $branch),
            // GSTINs used before, to pick from while typing
            'gstins' => Expense::whereNotNull('supplier_gstin')->orderBy('id')->get(['supplier_gstin', 'paid_to', 'vendor_id'])->mapWithKeys(fn ($e) => [$e->supplier_gstin => $e->paid_to ?? '']),
            // Names used before, to pick from while typing
            'names' => Expense::where('type', $expense->type)->whereNotNull('paid_to')->distinct()->orderBy('paid_to')->limit(200)->pluck('paid_to'),
        ]);
    }

    /** Every active account of the branch, whatever the type of expense, plus the one the expense already has. @return Collection<int, BankAccount> */
    private function accounts(Branch $branch, Expense $expense): Collection
    {
        return BankAccount::withBalance()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
                ->when($expense->getOriginal('bank_account_id'), fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderByRaw("case type when 'cash' then 2 when 'card' then 1 else 0 end")->orderBy('name')->get();
    }

    /** Active customers or vendors of the branch, plus the one the expense already has. */
    private function parties(string $type, Branch $branch, Expense $expense): Builder
    {
        return Party::where('type', $type)->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->when($expense->getOriginal($type === 'vendor' ? 'vendor_id' : 'party_id'), fn ($w, $id) => $w->orWhere('id', $id)));
    }

    /** Next month (paid early) and the 12 before it. @return array<string, string> */
    private function salaryMonths(Expense $expense): array
    {
        $first = CarbonImmutable::today()->startOfMonth();
        $months = array_map(fn (int $i) => $first->subMonths($i), range(-1, 11));

        if ($expense->salary_month && ! collect($months)->contains(fn ($m) => $m->isSameMonth($expense->salary_month))) {
            $months[] = $expense->salary_month;
        }

        return collect($months)->mapWithKeys(fn ($m) => [$m->format('Y-m') => $m->format('F Y')])->all();
    }

    /** Whether the GST in the bill can be filled in: the branch files GST, and it is not a salary or personal. */
    private static function hasGst(Expense $expense, Branch $branch): bool
    {
        return ! in_array($expense->type, Expense::WITHOUT_GST, true) && $branch->files_gst && $branch->gstin !== null;
    }

    /** A closed year keeps its expenses. */
    private function refuseClosed(Expense $expense): ?RedirectResponse
    {
        $year = FinancialYear::forDate($expense->branch, $expense->expense_date);

        return $year?->isClosed() ? redirect()->route('expenses.index', ['month' => $expense->expense_date->format('Y-m')])
            ->with('warning', "{$year->code} is closed, so this expense can't be changed.") : null;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Expense $expense, Branch $branch): array
    {
        $type = $expense->type;
        $text = fn (string $key) => is_scalar($v = $request->input($key)) ? (preg_replace('/\s+/', ' ', trim((string) $v)) ?: null) : null;

        $long = fn (string $key) => is_scalar($v = $request->input($key)) ? (trim((string) $v) ?: null) : null;

        $request->merge([
            'amount' => str_replace([',', '₹', ' '], '', (string) $text('amount')),
            'paid_to' => $text('paid_to'),
            'reference' => $text('reference'),
            'description' => $long('description'),
            'notes' => $long('notes'),
        ]);

        $gst = self::hasGst($expense, $branch);

        if ($gst) {
            $amount = str_replace([',', '₹', ' '], '', (string) $text('gst_amount'));
            $request->merge(['gst_amount' => is_numeric($amount) && (float) $amount === 0.0 ? null : ($amount === '' ? null : $amount), 'supplier_gstin' => strtoupper(str_replace(' ', '', (string) $text('supplier_gstin'))) ?: null]);
        }

        $accounts = $this->accounts($branch, $expense)->keyBy('uid');
        $account = is_string($request->input('account')) ? $accounts->get($request->input('account')) : null;
        $categories = ExpenseCategory::where('type', $type)->pluck('id', 'uid');
        $party = fn (string $field) => $type === 'client' && is_string($request->input($field)) ? $this->parties($field, $branch, $expense)->firstWhere('uid', $request->input($field)) : null;
        [$customer, $vendor] = [$party('customer'), $party('vendor')];
        $months = $this->salaryMonths($expense);
        // Cash and credit cards say how it was paid. For a bank account, what is already known stays.
        $method = $account?->isCash() ? 'cash' : ($account?->isCard() ? 'card' : ($account && $account->id === $expense->getOriginal('bank_account_id') ? $expense->method : null));

        $data = $request->validate([
            'account' => ['bail', 'required', 'string', Rule::in($accounts->keys()->all())],
            'amount' => ['bail', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'expense_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today', function (string $a, string $value, Closure $fail) use ($branch, $account) {
                $date = CarbonImmutable::parse($value);

                if ($account && $date->lt($account->opening_date)) {
                    $fail("{$account->name} starts on {$account->opening_date->format('d M Y')}. Earlier money is already in its opening balance.");
                } elseif (($year = FinancialYear::forDate($branch, $date))?->isClosed()) {
                    $fail("{$year->code} is closed for {$branch->name}. Choose a later date.");
                }
            }],
            'category' => in_array($type, Expense::CATEGORISED, true) ? ['required', 'string', Rule::in($categories->keys()->all())] : ['exclude'],
            'customer' => $type === 'client' ? ['bail', 'required', 'string', fn (string $a, mixed $v, Closure $fail) => $customer ?? $fail('This customer is not available in this branch.')] : ['exclude'],
            'vendor' => $type === 'client' ? ['bail', 'nullable', 'string', fn (string $a, mixed $v, Closure $fail) => $vendor ?? $fail('This vendor is not available in this branch.')] : ['exclude'],
            'salary_month' => $type === 'salary' ? ['required', 'string', Rule::in(array_keys($months))] : ['exclude'],
            'paid_to' => $type === 'credit_card' ? ['exclude'] : [$type === 'salary' ? 'required' : 'nullable', 'string', 'max:160'],
            // What a card payment was for; the note of every other type
            'description' => $type === 'credit_card' ? ['required', 'string', 'max:255'] : ['nullable', 'string', 'max:1000'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => $type === 'credit_card' ? ['nullable', 'string', 'max:1000'] : ['exclude'],
            // The highest rate is 40%, so GST is never more than 40 of every 140 rupees.
            'gst_amount' => $gst ? ['bail', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', fn (string $a, mixed $v, Closure $fail) => is_numeric($request->input('amount')) && (float) $v > (float) $request->input('amount') * 40 / 140 + 1
                ? $fail('This is too high. Enter only the GST, not the whole amount.') : null] : ['exclude'],
            'supplier_gstin' => $gst ? ['bail', 'nullable', 'required_with:gst_amount', 'string', fn (string $a, string $v, Closure $fail) => match (true) {
                ! Gstin::isValid($v) => $fail('This GSTIN is not valid. Check it with the bill.'),
                $v === $branch->gstin => $fail('This is your own GSTIN. Enter the supplier\'s.'),
                default => null,
            }] : ['exclude'],
            'file' => ['bail', 'nullable', 'file', 'mimes:'.implode(',', ExpenseFiles::TYPES), 'max:'.ExpenseFiles::maxKb()],
        ], [
            'account.*' => 'Choose the account it was paid from.',
            'amount.required' => 'Enter the amount.',
            'amount.*' => 'Enter an amount above zero, with at most 2 decimals.',
            'expense_date.before_or_equal' => 'The date can\'t be in the future.',
            'category.*' => 'Choose a category.',
            'customer.required' => 'Choose the client.',
            'salary_month.*' => 'Choose the month.',
            'paid_to.required' => 'Enter the employee\'s name.',
            'description.required' => 'Enter what it was for.',
            'gst_amount.*' => 'Enter the GST amount, with at most 2 decimals.',
            'supplier_gstin.required_with' => 'Enter the GSTIN from the bill. Without it the GST can\'t be claimed.',
            'file.mimes' => 'Use a PDF, JPG, PNG or WebP file.',
            'file.*' => 'The file must be smaller than '.ExpenseFiles::maxLabel().'.',
        ]);

        return [
            'bank_account_id' => $account->id,
            'expense_category_id' => $categories[$data['category'] ?? ''] ?? null,
            'party_id' => $customer?->id,
            'vendor_id' => $vendor?->id,
            'salary_month' => isset($data['salary_month']) ? $data['salary_month'].'-01' : null,
            'expense_date' => $data['expense_date'],
            'amount' => $data['amount'],
            'paid_to' => $type === 'credit_card' ? $expense->paid_to : $data['paid_to'] ?? null,
            'description' => $data['description'] ?? null,
            'method' => $method,
            'reference' => $data['reference'] ?? null,
            'notes' => $type === 'credit_card' ? $data['notes'] ?? null : $expense->notes,
        ] + ($gst ? ['gst_amount' => $data['gst_amount'] ?? null, 'supplier_gstin' => $data['supplier_gstin'] ?? null] : [])
            // After a change to a type without GST nothing is left to claim
            + (in_array($type, Expense::WITHOUT_GST, true) ? ['gst_amount' => null, 'supplier_gstin' => null] : []);
    }

    private function record(string $what, Request $request, Expense $expense, array $more = []): void
    {
        $this->log->record("expense.{$what}", $request->user(), [
            'type' => $expense->type, 'amount' => (string) $expense->amount, 'date' => $expense->expense_date->format('Y-m-d'),
        ] + $more);
    }

    /** Back to the month of the expense, with the account's new balance; a warning if that is lower than it can be. */
    private function done(Expense $expense, string $message): RedirectResponse
    {
        $account = $expense->account;
        $balance = $account->balance();
        $redirect = redirect()->route('expenses.index', ['month' => $expense->expense_date->format('Y-m')])->with('success', $account->isCard() && $balance < 0
            ? "{$message} ".Money::inr(-$balance)." is now to pay on {$account->name}. This one is on the bill of ".CardBills::dateFor($account, $expense->expense_date)->format('d M Y').'.'
            : "{$message} {$account->name} now has ".Money::inr($balance).'.');

        return $account->floor() !== null && $balance < $account->floor()
            ? $redirect->with('warning', "{$account->name} is now {$account->belowFloor()}. Check that every entry is right.") : $redirect;
    }
}

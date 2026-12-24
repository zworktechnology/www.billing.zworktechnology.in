<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Models\AuthLog;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use App\Models\TaxInvoice;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Services\Settlement;
use App\Support\Gstin;
use App\Support\Ledger;
use App\Support\Performance;
use App\Support\Period;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Customers and vendors share everything but their type; see the two small subclasses. */
abstract class PartyController extends Controller implements HasMiddleware
{
    protected const TYPE = '';

    /** Tabs that list invoices. */
    private const DOCUMENTS = ['proforma-invoices' => Proforma::class, 'tax-invoices' => TaxInvoice::class, 'non-tax-invoices' => NonTaxInvoice::class];

    /** Tabs that need a permission of their own. */
    private const GUARDED = self::DOCUMENTS + ['payment-receipts' => Receipt::class];

    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current, private readonly Settlement $settlement) {}

    public static function middleware(): array
    {
        $module = static::TYPE.'s';

        return [
            new Middleware("permission:{$module}.view", only: ['index', 'show']),
            new Middleware("permission:{$module}.create", only: ['create', 'store']),
            new Middleware("permission:{$module}.update", only: ['edit', 'update']),
            new Middleware("permission:{$module}.delete", only: ['destroy']),
        ];
    }

    /**
     * The tabs beside Overview: address => [label, icon]. Each shows the view in parties/tabs with the same name.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tabs(): array
    {
        // Vendors don't get invoices or bills here: only what they are paid counts.
        $documents = static::TYPE === 'vendor' ? [] : [
            'proforma-invoices' => ['Proforma Invoice', 'ri-draft-line'],
            'tax-invoices' => ['Tax Invoice', 'ri-file-list-3-line'],
            'non-tax-invoices' => ['Non Tax Invoice', 'ri-file-text-line'],
            'payment-receipts' => ['Payment Receipt', 'ri-bank-card-line'],
            'ledger' => ['Ledger', 'ri-book-2-line'],
        ];

        return $documents + [
            'expenses' => ['Expenses', 'ri-shopping-bag-3-line'],
            'activity' => ['Activity', 'ri-history-line'],
        ];
    }

    /** Overview and the tabs this person may open. @return array<string, array{0: string, 1: string}> */
    public static function visibleTabs(): array
    {
        $tabs = ['overview' => ['Overview', 'ri-layout-grid-line']] + static::tabs();

        return array_filter($tabs, fn (string $tab) => match (true) {
            isset(self::GUARDED[$tab]) => Gate::allows(self::GUARDED[$tab]::MODULE.'.view'),
            $tab === 'ledger' => Gate::allows('reports.ledger'),
            $tab === 'expenses' => Gate::allows('expenses.view'),
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    public function index(Request $request): View
    {
        $branch = $this->current->get($request->user());
        $everywhere = $request->query('branch') === 'all';
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $scope = fn () => Party::where('type', static::TYPE)
            ->when(! $everywhere, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($branch?->id)));

        return $this->page('index', [
            'branch' => $branch,
            'everywhere' => $everywhere,
            'status' => $status,
            'counts' => ['' => $scope()->count(), 'active' => $scope()->where('is_active', true)->count(), 'inactive' => $scope()->where('is_active', false)->count()],
            'parties' => $scope()->with('branches:id,name,code')
                ->when(static::TYPE === 'customer', fn ($q) => $q->withBalance($this->billTypes()))
                ->search($request->query('q'))
                ->when($status, fn ($q) => $q->where('is_active', $status === 'active'))
                ->orderByRaw('coalesce(company_name, name)')->orderBy('id')
                ->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Request $request, Party $party, string $tab = 'overview'): View
    {
        $this->guard($party);
        $tabs = static::visibleTabs();
        abort_unless(isset($tabs[$tab]), 403);

        return $this->page('show', [
            'party' => $party->load('branches'),
            'tab' => $tab,
            'tabs' => $tabs,
            'money' => static::TYPE === 'customer' ? $this->money($party) : null,
            'model' => $model = self::DOCUMENTS[$tab] ?? null,
            'documents' => $model
                ? $model::whereBelongsTo($party)->with('branch:id,code,name')->when($model !== Proforma::class, fn ($q) => $q->withReceived())->orderByDesc('invoice_date')->orderByDesc('id')->paginate(20) : null,
            'receipts' => $tab === 'payment-receipts'
                ? $party->receipts()->with(['branch:id,code,name', 'account:id,name', 'allocations.invoice'])->orderByDesc('receipt_date')->orderByDesc('id')->paginate(20) : null,
            'period' => $period = Period::fromRequest($request, $tab === 'overview' ? 'all' : 'dates'),
            'performance' => $tab === 'overview' && Gate::allows(static::TYPE === 'vendor' ? 'expenses.view' : 'reports.performance') ? new Performance($period) : null,
            'paid' => static::TYPE === 'vendor' && Gate::allows('expenses.view') ? $this->paid($party) : null,
            'expenses' => $tab === 'expenses' ? $this->expenses($party)->with(['branch:id,code,name', 'account:id,uid,name,type', 'category', 'party', 'vendor'])->orderByDesc('expense_date')->orderByDesc('id')->paginate(20) : null,
            'spent' => $tab === 'expenses' ? (float) $this->expenses($party)->sum('amount') : 0.0,
            'ledger' => $tab === 'ledger' ? new Ledger($party, $period->from, $period->to) : null,
            'activity' => $tab === 'activity' ? $this->activity($party) : null,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        return $branch
            ? $this->form(new Party, [$branch->uid])
            : redirect()->route(static::TYPE.'s.index')->with('warning', 'Add a branch first.');
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $branches] = $this->validated($request);

        // Two people saving at the same moment could get the same number; the second one tries again.
        $party = retry(3, fn () => DB::transaction(function () use ($data, $branches) {
            $party = (new Party($data))->forceFill(['type' => static::TYPE, 'number' => Party::nextNumber(static::TYPE)]);
            $party->save();
            $party->branches()->sync($branches);

            return $party;
        }), 50, fn ($e) => $e instanceof UniqueConstraintViolationException);

        $this->log->record(static::TYPE.'.created', $request->user(), ['code' => $party->code()]);

        return redirect()->route(static::TYPE.'s.show', $party)->with('success', "{$party->displayName()} added as {$party->code()}.");
    }

    public function edit(Party $party): View
    {
        $this->guard($party);

        return $this->form($party, $party->branches->pluck('uid')->all());
    }

    public function update(Request $request, Party $party): RedirectResponse
    {
        $this->guard($party);
        [$data, $branches] = $this->validated($request, $party);

        $changed = DB::transaction(function () use ($party, $data, $branches) {
            $this->settlement->lock($party->id);
            $party->fill($data);
            $changed = array_keys($party->getDirty());
            $party->save();

            if (array_intersect(['old_balance', 'old_balance_branch_id'], $changed)) {
                $this->settlement->resettleOldBalance($party);
            }

            return array_filter($party->branches()->sync($branches)) ? [...$changed, 'branches'] : $changed;
        });

        if ($changed) {
            $this->log->record(static::TYPE.'.updated', $request->user(), ['code' => $party->code(), 'fields' => $changed]);
        }

        return redirect()->route(static::TYPE.'s.show', $party)->with('success', "{$party->displayName()} updated.");
    }

    public function destroy(Request $request, Party $party): RedirectResponse
    {
        $this->guard($party);

        if ($party->proformas()->exists() || $party->taxInvoices()->exists() || $party->nonTaxInvoices()->exists() || $party->receipts()->exists() || $this->expenses($party)->exists()) {
            return back()->with('warning', "{$party->displayName()} has invoices, payments or expenses, so it can't be deleted. Make it inactive instead.");
        }

        if ($party->domains()->exists()) {
            return back()->with('warning', "{$party->displayName()} has domains or servers, so it can't be deleted. Delete those first, or make the customer inactive.");
        }

        if ($party->old_balance !== null) {
            return back()->with('warning', "{$party->displayName()} has an old balance, so it can't be deleted. Make it inactive instead.");
        }

        $party->delete();
        $this->log->record(static::TYPE.'.deleted', $request->user(), ['code' => $party->code()]);

        return redirect()->route(static::TYPE.'s.index')->with('success', "{$party->displayName()} deleted.");
    }

    /* ---------------------------------------------------------------- */

    /**
     * What a customer was billed, paid and still owes in all branches, without cancelled ones
     * and invoice types this person may not see.
     *
     * @return array{invoiced: float, received: float, balance: float, unpaid: int, advance: float, old: float}
     */
    private function money(Party $party): array
    {
        $types = $this->billTypes();
        $bills = fn () => Bill::whereBelongsTo($party)->whereIn('type', $types)->whereNull('cancelled_at');
        $received = (float) $party->receipts()->whereNull('cancelled_at')->sum('amount');
        $used = (float) ReceiptAllocation::whereHas('receipt', fn ($q) => $q->whereBelongsTo($party)->whereNull('cancelled_at'))->sum('amount');
        $invoiced = (float) $bills()->sum('net');
        $balance = Bill::outstanding($bills());
        $old = $party->oldBalanceDue();
        $all = Gate::allows(Receipt::MODULE.'.view');

        return [
            'invoiced' => $invoiced,
            'received' => $all ? $received : round($invoiced - $balance + (float) $party->old_balance - $old, 2),
            'balance' => round($balance + $old, 2),
            'old' => $old,
            'unpaid' => $bills()->open()->count(),
            'advance' => $all ? round($received - $used, 2) : 0.0,
        ];
    }

    /** The kinds of invoices this user may see. @return list<string> */
    private function billTypes(): array
    {
        return array_values(array_map(fn ($model) => $model::DOCUMENT, array_filter([TaxInvoice::class, NonTaxInvoice::class], fn ($model) => Gate::allows($model::MODULE.'.view'))));
    }

    /** What was spent on a customer, or paid to a vendor. */
    private function expenses(Party $party): Builder
    {
        return static::TYPE === 'vendor' ? Performance::expensesOf($party) : $party->expenses()->getQuery();
    }

    /** What a vendor was paid in all branches. @return array{total: float, payments: int, year: float, last: CarbonImmutable|null} */
    private function paid(Party $party): array
    {
        $row = (new Performance(Period::all()))->vendors()->get($party->id);
        $year = (new Performance(Period::fromRequest(new Request)))->vendors()->get($party->id);

        return ['total' => $row['paid'] ?? 0.0, 'payments' => $row['payments'] ?? 0, 'year' => $year['paid'] ?? 0.0, 'last' => $row['last'] ?? null];
    }

    /** Who added and changed this record, newest first. */
    private function activity(Party $party): LengthAwarePaginator
    {
        return AuthLog::with('user:id,name')
            ->whereIn('event', [static::TYPE.'.created', static::TYPE.'.updated'])
            ->where('context->code', $party->code())
            ->latest('id')->paginate(20);
    }

    /** A vendor can't be opened through the customer pages, or the other way round. */
    private function guard(Party $party): void
    {
        abort_unless($party->type === static::TYPE, 404);
    }

    private function page(string $view, array $data): View
    {
        return view("parties.{$view}", $data + ['type' => static::TYPE, 'module' => static::TYPE.'s', 'isVendor' => static::TYPE === 'vendor']);
    }

    /** @param  list<string>  $selected  codes of the ticked branches */
    private function form(Party $party, array $selected): View
    {
        return $this->page('form', ['party' => $party, 'branches' => $this->branchChoices($party), 'selected' => $selected]);
    }

    /** Active branches, plus inactive ones the party already has. @return Collection<int, Branch> */
    private function branchChoices(?Party $party): Collection
    {
        $linked = $party?->exists ? $party->branches()->pluck('branches.id') : [];

        return Branch::where('is_active', true)->orWhereIn('id', $linked)->orderBy('name')->get(['id', 'uid', 'name', 'code', 'is_active']);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} the party's fields and its branch ids */
    private function validated(Request $request, ?Party $party = null): array
    {
        $vendor = static::TYPE === 'vendor';
        $business = $request->input('kind') === 'business';
        $abroad = $request->input('gst_treatment') === 'overseas';
        $registered = in_array($request->input('gst_treatment'), Party::WITH_GSTIN, true);

        $text = fn (string $key) => preg_replace('/\s+/', ' ', trim((string) $request->input($key))) ?: null;
        $upper = fn (string $key) => strtoupper(preg_replace('/\s+/', '', (string) $request->input($key))) ?: null;
        $amount = fn (string $key) => ($v = str_replace([',', '₹', '%', ' '], '', (string) $request->input($key))) === '' ? null : $v;

        $gstin = $registered ? $upper('gstin') : null;
        $goodGstin = $gstin && Gstin::isValid($gstin);

        // Fields hidden in the form are emptied, whatever was typed before they were hidden.
        $request->merge([
            'name' => $text('name'),
            'designation' => $business ? $text('designation') : null,
            'company_name' => $business ? $text('company_name') : null,
            'opening_date' => $business ? $text('opening_date') : null,
            'mobile' => $this->phone($request->input('mobile'), $abroad),
            'whatsapp' => $this->phone($request->input('whatsapp'), $abroad),
            'email' => mb_strtolower((string) $text('email')) ?: null,
            'website' => ($site = $text('website')) && ! preg_match('#^https?://#i', $site) ? 'https://'.$site : $site,
            'gstin' => $gstin,
            'pan' => $abroad ? null : ($goodGstin ? substr($gstin, 2, 10) : $upper('pan')), // a GSTIN contains the PAN
            'udyam_number' => $vendor && ! $abroad ? $upper('udyam_number') : null,
            'address' => $text('address'),
            'city' => $text('city'),
            'state' => $abroad ? $text('region') : ($request->input('state') ?: ($goodGstin ? Gstin::state($gstin) : null)),
            'pincode' => $upper('pincode'),
            'country' => $abroad ? $text('country') : 'India',
            'credit_limit' => $vendor ? null : $amount('credit_limit'),
            'old_balance' => $vendor || is_numeric($old = $amount('old_balance')) && (float) $old === 0.0 ? null : $amount('old_balance'),
            'tds_percent' => $abroad && ! $vendor ? null : $amount('tds_percent'),
            'bank_holder' => $vendor ? $text('bank_holder') : null,
            'bank_name' => $vendor ? $text('bank_name') : null,
            'bank_account' => $vendor ? $upper('bank_account') : null,
            'bank_code' => $vendor ? $upper('bank_code') : null,
            'upi_id' => $vendor && ! $abroad ? $text('upi_id') : null,
            'notes' => trim((string) $request->input('notes')) ?: null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $phone = $abroad ? 'regex:/^\+\d{7,15}$/' : 'regex:'.Phone::LOCAL_PATTERN;
        $choices = $this->branchChoices($party)->pluck('id', 'uid');

        $ticked = array_values(array_filter((array) $request->input('branches'), fn ($uid) => is_string($uid) && $choices->has($uid)));
        $owed = $request->filled('old_balance');

        $data = $request->validate([
            'kind' => ['required', Rule::in(['business', 'individual'])],
            'name' => ['nullable', 'required_if:kind,individual', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'required_without:email', $phone],
            'whatsapp' => ['nullable', $phone],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:today'],
            'wedding_date' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:+2 years', ...$request->filled('birth_date') ? ['after:birth_date'] : []],
            'opening_date' => ['nullable', 'date_format:Y-m-d', 'after:1800-01-01', 'before:+2 years'],
            'company_name' => ['nullable', 'required_if:kind,business', 'string', 'max:160'],
            'gst_treatment' => ['required', Rule::in(array_keys(Party::GST_TREATMENTS))],
            'gstin' => [Rule::requiredIf($registered), 'nullable', 'string', fn (string $a, mixed $value, Closure $fail) => $this->checkGstin($value, $request, $party, $fail)],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'udyam_number' => ['nullable', 'regex:/^UDYAM-[A-Z]{2}-\d{2}-\d{7}$/'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => $abroad ? ['nullable', 'string', 'max:80'] : ['required', Rule::in(Gstin::STATES)],
            'pincode' => $abroad ? ['nullable', 'string', 'max:12'] : ['nullable', 'digits:6'],
            'country' => ['required', 'string', 'max:80', ...$abroad ? ['not_regex:/^india$/i'] : []],
            'payment_days' => ['required', 'integer', Rule::in(array_keys(Party::PAYMENT_DAYS))],
            'credit_limit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999'],
            'old_balance' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'old_balance_date' => $owed ? ['bail', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:today'] : ['exclude'],
            'old_balance_branch' => $owed && count($ticked) > 1 ? ['required', Rule::in($ticked)] : ['exclude'],
            'tds_percent' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:40'],
            'bank_holder' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account' => ['nullable', 'required_with:bank_code', $abroad ? 'regex:/^[A-Z0-9]{4,34}$/' : 'regex:/^\d{6,18}$/'],
            'bank_code' => ['nullable', 'required_with:bank_account', $abroad ? 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/' : 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'upi_id' => ['nullable', 'max:100', 'regex:/^[A-Za-z0-9._-]+@[A-Za-z0-9]+$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'branches' => ['required', 'array'],
            'branches.*' => ['string', 'distinct', Rule::in($choices->keys()->all())],
        ], [
            'name.required_if' => 'Enter the person\'s name.',
            'company_name.required_if' => 'Enter the business name.',
            'mobile.required_without' => 'Enter a mobile number or an email.',
            'mobile.regex' => $abroad ? 'Enter the number with its country code, like +1 415 555 0100.' : 'Enter a valid 10-digit Indian mobile number.',
            'whatsapp.regex' => $abroad ? 'Enter the number with its country code, like +1 415 555 0100.' : 'Enter a valid 10-digit Indian mobile number.',
            'birth_date.*' => 'Check the birth date.',
            'wedding_date.*' => 'Check the wedding date.',
            'opening_date.*' => 'Check the opening date.',
            'old_balance.*' => 'Enter an amount above zero, with at most 2 decimals.',
            'old_balance_date.*' => 'Enter the date of the old balance. It can\'t be in the future.',
            'old_balance_branch.*' => 'Choose one of the branches ticked above.',
            'gstin.required' => 'Enter the GSTIN, or choose "Not registered".',
            'pan.regex' => 'A PAN looks like ABCDE1234F.',
            'udyam_number.regex' => 'A Udyam number looks like UDYAM-TN-00-1234567.',
            'state.required' => 'Choose the state. It decides which GST is charged.',
            'country.not_regex' => 'For India, choose another GST type.',
            'bank_account.required_with' => 'Enter the account number too.',
            'bank_account.regex' => 'Check the account number.',
            'bank_code.required_with' => $abroad ? 'Enter the SWIFT code too.' : 'Enter the IFSC code too.',
            'bank_code.regex' => $abroad ? 'A SWIFT code has 8 or 11 characters.' : 'An IFSC code looks like HDFC0001234.',
            'upi_id.regex' => 'A UPI ID looks like name@bank.',
            'branches.required' => 'Choose at least one branch.',
            'branches.*.in' => 'One of these branches is not available.',
        ], ['tds_percent' => 'TDS rate', 'gst_treatment' => 'GST type', 'pincode' => 'PIN code', 'payment_days' => 'payment terms']);

        $branches = $choices->only($data['branches'])->values()->all();
        $data['old_balance_date'] ??= null;
        $data['old_balance_branch_id'] = $owed ? $choices[$data['old_balance_branch'] ?? $ticked[0]] : null; // each branch has its own accounts
        unset($data['branches'], $data['old_balance_branch']);

        return [$data, $branches];
    }

    private function checkGstin(string $gstin, Request $request, ?Party $party, Closure $fail): void
    {
        if (! Gstin::isValid($gstin)) {
            $fail('This GSTIN is not valid. Check each character.');
        } elseif (Gstin::state($gstin) !== $request->input('state')) {
            $fail('This GSTIN is for '.Gstin::state($gstin).', but the state below is '.$request->input('state').'.');
        } elseif ($same = Party::where('type', static::TYPE)->where('gstin', $gstin)->when($party, fn ($q) => $q->whereKeyNot($party->id))->first()) {
            $fail("{$same->displayName()} ({$same->code()}) already has this GSTIN. Edit it and add the branch there.");
        }
    }

    /** India: the 10 digits, without +91 or a leading 0. Abroad: + and all digits. */
    private function phone(mixed $value, bool $abroad): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        if ($digits === '') {
            return null;
        }

        return $abroad ? '+'.$digits : preg_replace('/^(?:91(?=\d{10}$)|0(?=\d{10}$))/', '', $digits);
    }
}

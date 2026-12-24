<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Domain;
use App\Models\DomainBill;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\NonTaxInvoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\SalesDocument;
use App\Models\TaxInvoice;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Domains and servers that customers renew every year, and the bills for them. */
class DomainController extends Controller implements HasMiddleware
{
    private const PER_PAGE = 20;

    public const FILTERS = ['' => 'All', 'due' => 'To bill now', 'unpaid' => 'Not paid', 'stopped' => 'Stopped'];

    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:domains.view', only: ['index', 'show', 'bill']),
            new Middleware('permission:domains.create', only: ['create', 'store']),
            new Middleware('permission:domains.update', only: ['edit', 'update', 'mark', 'unmark', 'paid']),
            new Middleware('permission:domains.delete', only: ['destroy']),
        ];
    }

    /** All branches unless asked otherwise, so no renewal is missed. The soonest comes first; the day is worked out here, not in the database. */
    public function index(Request $request): View
    {
        $branch = $this->current->get($request->user());
        $only = $request->query('branch') === 'this' && $branch;
        $filter = is_string($request->query('show')) && isset(self::FILTERS[$request->query('show')]) ? $request->query('show') : '';
        $all = Domain::query()->when($only, fn ($q) => $q->where('branch_id', $branch->id))
            ->search(is_string($request->query('q')) ? $request->query('q') : null)
            ->withPayments()->with(['party', 'branch:id,code,name'])->get()->toBase();

        $groups = [
            '' => $all->sortBy(fn (Domain $d) => [! $d->is_active, $d->soonest()]),
            'due' => $all->filter(fn (Domain $d) => $d->toBill() !== [])->sortBy(fn (Domain $d) => $d->soonest()),
            'unpaid' => $all->filter->hasUnpaidBill()->sortBy(fn (Domain $d) => $d->soonest()),
            'stopped' => $all->where('is_active', false),
        ];
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('domains.index', [
            'branch' => $branch,
            'only' => $only,
            'filter' => $filter,
            'counts' => array_map(fn ($g) => $g->count(), $groups),
            'domains' => (new LengthAwarePaginator($groups[$filter]->forPage($page, self::PER_PAGE)->values(), $groups[$filter]->count(), self::PER_PAGE, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }

    public function show(Domain $domain): View
    {
        $domain = Domain::withPayments()->with(['party', 'branch', 'bills.creator:id,name'])->findOrFail($domain->id);

        $toBill = array_keys($domain->toBill());

        return view('domains.show', [
            'domain' => $domain,
            'types' => $this->types($domain),
            'toBill' => $toBill,
            'payable' => $toBill && request()->user()->can('domains.update') ? $this->documents($domain) : collect(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        return $branch ? $this->form(new Domain, $branch) : redirect()->route('domains.index')->with('warning', 'Add a branch first.');
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->current->get($request->user());

        if (! $branch || $request->input('branch') !== $branch->uid) {
            return redirect()->route('domains.create')->with('warning', 'The branch was switched in another tab, so nothing was saved. Fill in the form again for this branch.');
        }

        $domain = (new Domain)->forceFill(['branch_id' => $branch->id, 'created_by' => $request->user()->id]);
        $this->fill($domain, $request, $branch)->save();
        $this->log->record('domain.created', $request->user(), ['name' => $domain->name]);

        return redirect()->route('domains.show', $domain)->with('success', "{$domain->name} added. You will be reminded ".Domain::REMIND_DAYS.' days before each renewal.');
    }

    public function edit(Domain $domain): View
    {
        return $this->form($domain, $domain->branch);
    }

    public function update(Request $request, Domain $domain): RedirectResponse
    {
        $this->fill($domain, $request, $domain->branch)->save();
        $this->log->record('domain.updated', $request->user(), ['name' => $domain->name]);

        return redirect()->route('domains.show', $domain)->with('success', "{$domain->name} updated.");
    }

    public function destroy(Request $request, Domain $domain): RedirectResponse
    {
        $domain->delete();
        $this->log->record('domain.deleted', $request->user(), ['name' => $domain->name]);

        return redirect()->route('domains.index')->with('success', "{$domain->name} deleted.");
    }

    /** Opens the new bill of the chosen kind, filled in for the chosen renewals. */
    public function bill(Request $request, Domain $domain): RedirectResponse
    {
        $services = array_values(array_intersect($domain->services(), (array) $request->query('services')));
        $module = $request->query('type');

        if (! $services || ! is_string($module) || ! isset($this->types($domain)[$module])) {
            return redirect()->route('domains.show', $domain)->with('warning', $services ? 'Choose which bill to make.' : 'Choose what to bill: domain, server or both.');
        }

        return redirect()->route("{$module}.create", ['domain' => $domain->uid, 'services' => $services]);
    }

    /** For renewals that are on a bill already: one of this customer's bills, or the number of one made outside this software. */
    public function mark(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate([
            'renew' => ['required', 'array:'.implode(',', $domain->services())],
            'renew.*' => ['required', 'date_format:Y-m-d'],
            'bill' => ['required', 'string'],
            'bill_number' => ['nullable', 'required_if:bill,other', 'string', 'max:60'],
            'paid' => ['nullable', 'boolean'],
        ], [
            'renew.*' => 'Choose what was billed: domain, server or both.',
            'bill.*' => 'Choose the bill.',
            'bill_number.required_if' => 'Enter the number on the bill.',
        ]);

        $document = $data['bill'] === 'other' ? null : $this->documents($domain)->firstWhere('uid', $data['bill']);

        if (! $document && $data['bill'] !== 'other') {
            throw ValidationException::withMessages(['bill' => 'This bill was cancelled, deleted or belongs to another customer. Choose another one.']);
        }

        $marked = DB::transaction(function () use ($request, $domain, $data, $document) {
            $locked = Domain::lockForUpdate()->findOrFail($domain->id);

            foreach ($data['renew'] as $service => $day) {
                if ($locked->nextDue($service)->format('Y-m-d') !== $day) {
                    return false;
                }

                // Last year's bill, chosen by mistake.
                $before = $document ? $locked->bills->first(fn (DomainBill $b) => $b->service === $service && $b->document()?->uid === $document->uid) : null;

                if ($before) {
                    throw ValidationException::withMessages(['bill' => "{$document->number} is already used for the {$service} renewal of {$before->due_date->format('d M Y')}."]);
                }
            }

            foreach ($data['renew'] as $service => $day) {
                $locked->bills()->updateOrCreate(['service' => $service, 'due_date' => CarbonImmutable::parse($day)], [
                    'proforma_id' => $document instanceof Proforma ? $document->id : null,
                    'invoice_id' => $document instanceof Invoice ? $document->id : null,
                    'bill_number' => $document ? null : $data['bill_number'],
                    'paid_on' => ! $document && $request->boolean('paid') ? today() : null,
                    'created_by' => $request->user()->id,
                ]);
            }

            return true;
        });

        if (! $marked) {
            return redirect()->route('domains.show', $domain)->with('warning', 'This renewal was already billed or changed. Check the dates again.');
        }

        $this->log->record('domain.marked_billed', $request->user(), ['name' => $domain->name]);

        return redirect()->route('domains.show', $domain)->with('success', Domain::names(array_keys($data['renew'])).' renewal is on bill '.($document?->number ?? $data['bill_number']).'.');
    }

    /** Marks a bill made outside this software as paid, or takes that back. Other bills are paid with a payment receipt. */
    public function paid(Domain $domain, DomainBill $bill): RedirectResponse
    {
        abort_unless($bill->domain_id === $domain->id && $bill->byHand(), 404);
        $paid = $bill->paid_on ? null : today();

        // One bill for both the domain and the server is paid once.
        $domain->bills()->whereNull('proforma_id')->whereNull('invoice_id')
            ->where(fn ($q) => $q->whereKey($bill->id)->when($bill->bill_number, fn ($w, $number) => $w->orWhere('bill_number', $number)))
            ->update(['paid_on' => $paid]);

        return redirect()->route('domains.show', $domain)->with('success', $paid ? 'Marked as paid.' : 'Marked as not paid.');
    }

    /** Takes a bill off a renewal. The bill itself stays. */
    public function unmark(Domain $domain, DomainBill $bill): RedirectResponse
    {
        abort_unless($bill->domain_id === $domain->id, 404);
        $bill->delete();

        return redirect()->route('domains.show', $domain)->with('success', 'The renewal has to be billed again.');
    }

    /* ---------------------------------------------------------------- */

    /** The bills this person may make, the usual one first. @return array<string, string> module => label */
    private function types(Domain $domain): array
    {
        $gst = FinancialYear::current($domain->branch)?->chargesGst() ?? false;
        $models = $gst ? [TaxInvoice::class, NonTaxInvoice::class, Proforma::class] : [NonTaxInvoice::class, Proforma::class];

        return collect($models)->filter(fn ($m) => request()->user()->can($m::MODULE.'.create'))->mapWithKeys(fn ($m) => [$m::MODULE => $m::LABEL])->all();
    }

    /** This customer's bills that this person may see, newest first. A proforma that became an invoice is left out. @return Collection<int, SalesDocument> */
    private function documents(Domain $domain): Collection
    {
        return collect([TaxInvoice::class, NonTaxInvoice::class, Proforma::class])->filter(fn ($m) => request()->user()->can($m::MODULE.'.view'))
            ->flatMap(fn ($m) => $m::where('party_id', $domain->party_id)->whereNull('cancelled_at')->get())
            ->reject(fn (SalesDocument $d) => $d->invoice() !== null)->sortByDesc(fn (SalesDocument $d) => [$d->invoice_date, $d->id])->values();
    }

    private function form(Domain $domain, Branch $branch): View
    {
        return view('domains.form', [
            'domain' => $domain,
            'branch' => $branch,
            'customers' => $this->customers($branch, $domain)->orderByRaw('coalesce(company_name, name)')->get(),
        ]);
    }

    /** Active customers of the branch, plus the one it already has. */
    private function customers(Branch $branch, Domain $domain): Builder
    {
        return Party::where('type', 'customer')->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->when($domain->party_id, fn ($w, $id) => $w->orWhere('id', $id)));
    }

    private function fill(Domain $domain, Request $request, Branch $branch): Domain
    {
        $text = fn (string $key) => is_scalar($v = $request->input($key)) ? trim((string) $v) : '';
        $request->merge([
            // "https://www.Example.com/" is the same as "example.com"
            'name' => rtrim(preg_replace('~^(https?://)?(www\.)?~', '', mb_strtolower(preg_replace('/\s+/', ' ', $text('name')))), '/'),
            'notes' => $text('notes') ?: null,
            'is_active' => $domain->exists ? $request->boolean('is_active') : true,
        ]);

        $rules = [
            'customer' => ['required', 'string'],
            'name' => ['required', 'string', 'max:150', Rule::unique('domains', 'name')->ignore($domain->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];

        foreach (array_keys(Domain::SERVICES) as $service) {
            $rules["{$service}_day"] = ['nullable', "required_with:{$service}_month", 'integer', 'between:1,31'];
            $rules["{$service}_month"] = ['nullable', "required_with:{$service}_day", 'integer', 'between:1,12'];
        }

        $data = $request->validate($rules, [
            'customer.required' => 'Choose the customer.',
            'name.required' => 'Enter the domain or website name.',
            'name.unique' => 'This name is already in the list.',
            '*_day.*' => 'Choose the day.',
            '*_month.*' => 'Choose the month.',
        ]);

        $customer = $this->customers($branch, $domain)->firstWhere('uid', $data['customer']);
        $wrong = $customer ? [] : ['customer' => 'This customer is not available in this branch.'];
        $today = CarbonImmutable::today();
        $restarted = $domain->exists && ! $domain->is_active && $data['is_active'];

        foreach (array_keys(Domain::SERVICES) as $service) {
            [$day, $month] = [(int) ($data["{$service}_day"] ?? 0) ?: null, (int) ($data["{$service}_month"] ?? 0) ?: null];

            if ($day && $day > CarbonImmutable::create(2028, $month)->daysInMonth) { // 2028 has a 29 February
                $wrong["{$service}_day"] = 'This month has no day '.$day.'.';
            }

            // A new one starts with its next renewal. After a change, a renewal of the last days may still be waiting.
            $from = $domain->{"{$service}_from"};
            $changed = $restarted || $domain->{"{$service}_day"} !== $day || $domain->{"{$service}_month"} !== $month;
            $data["{$service}_day"] = $day;
            $data["{$service}_month"] = $month;
            $data["{$service}_from"] = match (true) {
                $day === null => null,
                $from === null => $today,
                $changed => $from->max($today->subDays(Domain::REMIND_DAYS)),
                default => $from,
            };
        }

        if (! $data['domain_day'] && ! $data['server_day']) {
            $wrong += ['services' => 'Enter the renewal date of the domain, the server or both.'];
        }
        if ($wrong) {
            throw ValidationException::withMessages($wrong);
        }

        return $domain->fill(['party_id' => $customer->id] + $data);
    }
}

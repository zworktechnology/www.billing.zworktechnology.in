<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Domain;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Proforma;
use App\Models\ReceiptAllocation;
use App\Models\SalesDocument;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Services\Settlement;
use App\Support\DocumentLink;
use App\Support\InvoiceMath;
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

/** Proforma, tax and non tax invoices share everything but their type; see the small subclasses. */
abstract class SalesDocumentController extends Controller implements HasMiddleware
{
    /** @var class-string<SalesDocument> */
    protected const MODEL = SalesDocument::class;

    private const MAX_NET = 999999999999; // paise: ₹999 crore

    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current, private readonly Settlement $settlement) {}

    public static function middleware(): array
    {
        $module = static::MODEL::MODULE;

        return [
            new Middleware("permission:{$module}.view", only: ['index', 'report', 'show']),
            new Middleware("permission:{$module}.download", only: ['report']),
            new Middleware("permission:{$module}.create", only: ['create', 'store']),
            new Middleware("permission:{$module}.update", only: ['edit', 'update']),
            new Middleware("permission:{$module}.cancel", only: ['cancel', 'restore']),
            new Middleware("permission:{$module}.delete", only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        [$branch, $everywhere, $filters, $scope, $found] = $this->listing($request);
        $bills = is_subclass_of(static::MODEL, Invoice::class);
        $count = fn (Builder $all) => $filters->within($all)->count();

        return view('billing.index', [
            'branch' => $branch,
            'everywhere' => $everywhere,
            'here' => static::MODEL::where('branch_id', $branch?->id)->exists(),
            'counts' => ['this' => $count(static::MODEL::where('branch_id', $branch?->id)), 'all' => $count(static::MODEL::query())],
            'filters' => $filters,
            'customers' => $filters->customers($scope()),
            'figures' => $this->figures($filters, fn () => $filters->within($scope())->whereNull('cancelled_at')) + ($bills ? ['To receive' => $this->toReceive($scope())] : []),
            'sums' => $filters->any() ? ['Total' => (float) $found()->whereNull('cancelled_at')->sum('net')] + ($bills ? ['To receive' => Invoice::outstanding($found()->open())] : []) : [],
            'model' => static::MODEL,
            'documents' => $found()->with(['party', 'branch:id,code,name'])
                ->when($bills, fn (Builder $q) => $q->withReceived())
                ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    /** Everything the list shows with these filters, on one A4 paper to download or print. */
    public function report(Request $request): View|RedirectResponse
    {
        [$branch, $everywhere, $filters, , $found] = $this->listing($request);

        if (! $branch) {
            return redirect()->route(static::MODEL::MODULE.'.index')->with('warning', 'Add a branch first.');
        }

        $documents = $found()->with(['party', 'branch:id,code,name'])
            ->when(is_subclass_of(static::MODEL, Invoice::class), fn (Builder $q) => $q->withReceived())
            ->orderBy('invoice_date')->orderBy('id')->get();

        return view('reports.list', ListReport::invoices(static::MODEL, $documents, $branch, $everywhere, $filters) + ['back' => route(static::MODEL::MODULE.'.index', ['branch' => $everywhere ? 'all' : 'this'] + $filters->query())]);
    }

    /**
     * The branch, whether all branches are shown, the filters, all records of the branch, and those the filters leave.
     *
     * @return array{0: ?Branch, 1: bool, 2: ListFilters, 3: Closure(): Builder, 4: Closure(): Builder}
     */
    private function listing(Request $request): array
    {
        $branch = $this->current->get($request->user());
        $everywhere = $this->current->listsAll($request, $branch, static::MODEL);
        $choose = static::MODEL::taxed() === null; // only then there are two kinds to filter by
        $bills = is_subclass_of(static::MODEL, Invoice::class);
        $statuses = array_map(fn (array $s) => $s[0], static::MODEL::STATUSES);

        $filters = new ListFilters($request, 'invoice_date', [
            'status' => ['label' => 'All statuses', 'options' => $bills ? ['open' => 'To be paid'] + $statuses : $statuses],
            ...$choose ? ['type' => ['label' => 'All types', 'options' => ['tax' => 'With GST', 'non-tax' => 'Without GST']]] : [],
        ]);
        ['status' => $status] = $filters->chosen;
        $type = $filters->chosen['type'] ?? null;

        $scope = fn () => static::MODEL::query()->when(! $everywhere, fn ($q) => $q->where('branch_id', $branch?->id));
        $found = fn () => $filters->apply($scope())
            ->when($type, fn (Builder $q) => $q->where('with_tax', $type === 'tax'))
            ->when($status, fn (Builder $q) => $bills && $status === 'open' ? $q->open() : $q->ofStatus($status));

        return [$branch, $everywhere, $filters, $scope, $found];
    }

    /** Three sums above the list. @param  Closure(): Builder  $dated  those of the chosen dates, without cancelled @return array<string, array{0: string, 1: string}> */
    private function figures(ListFilters $filters, Closure $dated): array
    {
        $name = $filters->label();
        $sum = fn (string $column, ?bool $tax = null) => Money::inr((float) $dated()->when($tax !== null, fn ($q) => $q->where('with_tax', $tax))->sum($column));

        return [$filters->isCurrentMonth() ? 'This month' : 'Total' => [$sum('net'), "{$name}, without cancelled"]] + match (static::MODEL::taxed()) {
            null => ['With GST' => [$sum('net', true), $name], 'Without GST' => [$sum('net', false), $name]],
            true => ['Before GST' => [$sum('amount'), $name], 'GST' => [$sum('tax'), $name]],
            false => ['Invoices' => [(string) $dated()->count(), $name], 'Discount given' => [$sum('discount'), $name]],
        };
    }

    /** What customers still have to pay, of any date. @return array{0: string, 1: string} */
    private function toReceive(Builder $bills): array
    {
        $open = $bills->open();
        $count = $open->count();

        return [Money::inr(Invoice::outstanding($open)), $count ? $count.' unpaid '.Str::plural('invoice', $count).', all dates' : 'Everything is paid'];
    }

    public function show(SalesDocument $document): View
    {
        return view('billing.show', [
            'document' => $document->load(['items', 'party', 'branch', 'creator:id,name', 'financialYear', ...$document instanceof Invoice ? ['payments.receipt'] : []]),
            // A tax invoice is dated today, so today's year decides.
            'canTax' => $document instanceof Proforma && FinancialYear::current($document->branch)?->chargesGst(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        if (! $branch) {
            return redirect()->to(DocumentLink::to('index', static::MODEL))->with('warning', 'Add a branch first.');
        }

        $source = $this->source($request);

        if ($source && ($why = $this->cannotConvert($source, $branch))) {
            return redirect()->to(DocumentLink::to('show', $source))->with('warning', $why);
        }

        [$domain, $renew] = $this->renewal($request, $source);

        if ($domain && ($why = $this->cannotRenew($domain, $branch))) {
            return redirect()->route('domains.show', $domain)->with('warning', $why);
        }

        if (($customer = DocumentLink::customer()) && ! $this->customers($branch, $source)->exists()) {
            return redirect()->to(DocumentLink::to('index', static::MODEL))->with('warning', $customer->is_active
                ? "{$customer->displayName()} is not in {$branch->name}. Switch to another branch, or add this branch to the customer."
                : "{$customer->displayName()} is inactive.");
        }

        $year = FinancialYear::current($branch);

        if (! $year || $year->isClosed()) {
            return redirect()->to(DocumentLink::to('index', static::MODEL))->with('warning', "{$branch->name} has no open financial year for today. Add ".FinancialYear::codeFor(today()).' first, so invoices can get their number.');
        }

        if (static::MODEL::taxed() && ! $year->chargesGst()) {
            return redirect()->to(DocumentLink::to('index', static::MODEL))->with('warning', "{$branch->name} can't charge GST in {$year->code}. Make a non tax invoice instead.");
        }

        $document = new (static::MODEL)([
            'invoice_date' => today(),
            'with_tax' => static::MODEL::taxed() ?? $year->chargesGst(),
            'discount' => 0,
            'message' => config('invoice.message'),
            ...$source?->only(['party_id', 'bank_account_id', 'discount', 'message', 'notes']) ?? [],
            ...$domain?->only('party_id') ?? [],
        ]);

        if ($renew) {
            $document->setRelation('items', collect($renew)->map(fn (CarbonImmutable $due, string $service) => [
                'description' => $domain->particulars($service, $due), 'hsn' => config('invoice.hsn'), 'quantity' => 1, 'unit' => 'Y',
            ])->values());
        }

        // A tax invoice needs an HSN code and a GST rate on every line, which a proforma without GST doesn't have.
        if ($source) {
            $document->setRelation('items', $source->items->each(fn ($item) => $item->fill([
                'hsn' => $item->hsn ?? config('invoice.hsn'),
                'tax_rate' => $source->with_tax ? $item->tax_rate : config('invoice.tax_rate'),
            ])));
        }

        return $this->form($document, $branch, $year, $source, $domain, $renew);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->current->get($request->user());

        if (! $branch || $request->input('branch') !== $branch->uid) {
            return redirect()->to(DocumentLink::to('create', static::MODEL))->with('warning', 'The branch was switched in another tab, so nothing was saved. Fill in the form again for this branch.');
        }

        $source = $this->source($request);

        if ($source && ($why = $this->cannotConvert($source, $branch))) {
            return redirect()->to(DocumentLink::to('show', $source))->with('warning', $why);
        }

        [$domain] = $this->renewal($request, $source);

        if ($domain && ($why = $this->cannotRenew($domain, $branch))) {
            return redirect()->route('domains.show', $domain)->with('warning', $why);
        }

        [$data, $items, $year] = $this->validated($request, $branch, source: $source);

        if ($domain && $data['party_id'] !== $domain->party_id) {
            throw ValidationException::withMessages(['customer' => "This bill is for {$domain->name}, which belongs to {$domain->party->displayName()}."]);
        }

        $date = CarbonImmutable::parse($data['invoice_date']);
        $month = $date->format('my');

        // Two people saving at the same moment could get the same number; the second one tries again.
        $document = retry(3, fn () => DB::transaction(function () use ($data, $items, $year, $branch, $date, $month, $request, $source, $domain) {
            $this->settlement->lock($data['party_id']);

            // Two people converting the same proforma must not make two invoices.
            if ($source && Proforma::lockForUpdate()->findOrFail($source->id)->invoice()) {
                throw ValidationException::withMessages(['customer' => "{$source->number} already has an invoice."]);
            }

            $sequence = static::MODEL::nextSequence($year, $month);

            if ($sequence > 999) {
                throw ValidationException::withMessages(['invoice_date' => 'All 999 numbers of '.$date->format('F Y').' are used.']);
            }

            $document = (new (static::MODEL)($data))->forceFill([
                'branch_id' => $branch->id,
                'financial_year_id' => $year->id,
                'month' => $month,
                'sequence' => $sequence,
                'number' => $year->documentNumber(static::MODEL::DOCUMENT, $sequence, $date),
                'created_by' => $request->user()->id,
                ...$source ? ['proforma_id' => $source->id] : [],
            ]);
            $document->save();
            $document->items()->createMany($items);

            if ($domain) {
                $this->markRenewed($domain, (array) $request->input('renew'), $document);
            }

            if ($document instanceof Invoice) {
                $this->settlement->settle($document->party, $branch); // an advance pays it right away
            }

            return $document;
        }), 50, fn ($e) => $e instanceof UniqueConstraintViolationException);

        $this->log->record(self::event('created'), $request->user(), ['number' => $document->number] + ($source ? ['proforma' => $source->number] : []));

        $paid = $document instanceof Invoice ? $document->received() : 0;

        return redirect()->to(DocumentLink::to('show', $document))->with('success', static::MODEL::LABEL." {$document->number} created".($source ? " from {$source->number}" : '')
            .($document instanceof Invoice ? ", project code {$document->projectCode()}." : '.').($paid ? ' '.Money::inr($paid)." of the customer's advance was used for it." : ''));
    }

    public function edit(SalesDocument $document): View|RedirectResponse
    {
        return $this->refuseChange($document) ?? $this->form($document, $document->branch, $document->financialYear);
    }

    public function update(Request $request, SalesDocument $document): RedirectResponse
    {
        if ($refused = $this->refuseChange($document)) {
            return $refused;
        }

        [$data, $items] = $this->validated($request, $document->branch, $document);

        DB::transaction(function () use ($document, $data, $items) {
            $this->settlement->lock($document->party_id, $data['party_id']);
            $received = $document instanceof Invoice ? $document->received() : 0;

            if ($received && $data['party_id'] !== $document->party_id) {
                throw ValidationException::withMessages(['customer' => "{$document->number} already has payments, so its customer can't be changed."]);
            }
            if ($received > (float) $data['net']) {
                throw ValidationException::withMessages(['items' => Money::inr($received).' is already received for this invoice, so the total can\'t be less.']);
            }

            $document->update($data);
            $document->items()->delete();
            $document->items()->createMany($items);

            if ($document instanceof Invoice) {
                $this->settlement->settle($document->unsetRelation('party')->party, $document->branch);
            }
        });

        $this->log->record(self::event('updated'), $request->user(), ['number' => $document->number]);

        return redirect()->to(DocumentLink::to('show', $document))->with('success', "{$document->number} updated.");
    }

    public function cancel(Request $request, SalesDocument $document): RedirectResponse
    {
        if ($refused = $this->refuseClosed($document)) {
            return $refused;
        }

        if (! $document->cancelled_at) {
            if ($refused = $this->unlessPaid($document, fn () => $document->forceFill(['cancelled_at' => now()])->save())) {
                return $refused;
            }

            $this->log->record(self::event('cancelled'), $request->user(), ['number' => $document->number]);
        }

        return redirect()->to(DocumentLink::to('show', $document))->with('success', "{$document->number} cancelled.");
    }

    public function restore(Request $request, SalesDocument $document): RedirectResponse
    {
        if ($refused = $this->refuseClosed($document)) {
            return $refused;
        }

        if ($document instanceof Invoice && ($other = $document->proforma?->invoice()) && ! $other->is($document)) {
            return redirect()->to(DocumentLink::to('show', $document))->with('warning', "{$document->proforma->number} now has invoice {$other->number}, so {$document->number} stays cancelled.");
        }

        if ($document->cancelled_at) {
            DB::transaction(function () use ($document) {
                $this->settlement->lock($document->party_id);
                $document->forceFill(['cancelled_at' => null])->save();

                if ($document instanceof Invoice) {
                    $this->settlement->settle($document->party, $document->branch);
                }
            });
            $this->log->record(self::event('restored'), $request->user(), ['number' => $document->number]);
        }

        return redirect()->to(DocumentLink::to('show', $document))->with('success', "{$document->number} is open again.");
    }

    public function destroy(Request $request, SalesDocument $document): RedirectResponse
    {
        if ($refused = $this->refuseClosed($document)) {
            return $refused;
        }

        // What was paid for it goes back to the customer: to their other unpaid invoices, or kept as an advance.
        $freed = DB::transaction(function () use ($document) {
            $this->settlement->lock($document->party_id);
            $payments = $document instanceof Invoice ? $document->payments()->get() : new Collection;
            ReceiptAllocation::whereKey($payments->modelKeys())->delete();
            $document->delete();

            if ($payments->isNotEmpty()) {
                $this->settlement->settle($document->party, $document->branch);
            }

            return (float) $payments->sum('amount');
        });

        $this->log->record(self::event('deleted'), $request->user(), ['number' => $document->number] + ($freed ? ['freed' => (string) $freed] : []));

        return redirect()->to(DocumentLink::month($document))->with('success', "{$document->number} deleted.".($freed ? ' The '.Money::inr($freed).' paid for it is now used for other unpaid invoices of the customer, or kept as their advance.' : ''));
    }

    /* ---------------------------------------------------------------- */

    private static function event(string $what): string
    {
        return Str::snake(class_basename(static::MODEL)).'.'.$what;
    }

    /** The proforma to make this invoice from: "from" in the address or the form. */
    private function source(Request $request): ?Proforma
    {
        if (static::MODEL::taxed() === null || ! $request->filled('from')) {
            return null;
        }

        abort_unless($request->user()->can(Proforma::MODULE.'.view'), 403);

        return Proforma::where('uid', (string) $request->string('from'))
            ->when(DocumentLink::customer(), fn ($q, $customer) => $q->whereBelongsTo($customer))->firstOrFail();
    }

    /**
     * The domain this bill renews: "domain" in the address or the form, and which of its services.
     *
     * @return array{0: ?Domain, 1: array<string, CarbonImmutable>} the domain, and service => the day it renews
     */
    private function renewal(Request $request, ?Proforma $source): array
    {
        if ($source || DocumentLink::customer() || ! $request->filled('domain')) {
            return [null, []];
        }

        abort_unless($request->user()->can('domains.view'), 403);
        $domain = Domain::where('uid', (string) $request->string('domain'))->withBills()->with(['party', 'branch'])->firstOrFail();
        $services = array_intersect($domain->services(), (array) $request->query('services')) ?: array_keys($domain->toBill()) ?: $domain->services();

        return [$domain, collect($services)->mapWithKeys(fn (string $s) => [$s => $domain->nextDue($s)])->all()];
    }

    private function cannotRenew(Domain $domain, Branch $branch): ?string
    {
        $name = $domain->party->displayName();

        return match (true) {
            $domain->branch_id !== $branch->id => "{$domain->name} belongs to {$domain->branch->name}. Switch to that branch first, then make the bill.",
            $domain->party->trashed() || ! $domain->party->is_active => "{$name} is inactive, so no bill can be made. Make the customer active first.",
            ! $domain->party->branches()->whereKey($branch->id)->exists() => "{$name} is not in {$branch->name} any more. Add this branch to the customer first.",
            default => null,
        };
    }

    /** Notes which renewals this bill is for, so nobody is reminded of them again. @param  array<string, mixed>  $renew  service => day */
    private function markRenewed(Domain $domain, array $renew, SalesDocument $document): void
    {
        $domain = Domain::lockForUpdate()->findOrFail($domain->id);

        foreach (array_intersect_key($renew, array_flip($domain->services())) as $service => $day) {
            $due = $domain->nextDue($service);

            // Someone else may have billed it since this form was opened.
            if ($due->format('Y-m-d') !== $day) {
                throw ValidationException::withMessages(['renew' => "The {$service} renewal of {$domain->name} was billed or changed in the meantime. Open {$domain->name} again and check it."]);
            }

            $domain->bills()->updateOrCreate(['service' => $service, 'due_date' => $due], [
                'proforma_id' => $document instanceof Proforma ? $document->id : null,
                'invoice_id' => $document instanceof Invoice ? $document->id : null,
                'bill_number' => null,
                'paid_on' => null,
                'created_by' => $document->created_by,
            ]);
        }
    }

    private function cannotConvert(Proforma $proforma, Branch $branch): ?string
    {
        return match (true) {
            $proforma->cancelled_at !== null => "{$proforma->number} is cancelled. Open it again first.",
            $proforma->invoice() !== null => "{$proforma->number} already has invoice {$proforma->invoice()->number}.",
            $proforma->branch_id !== $branch->id => "{$proforma->number} belongs to {$proforma->branch->name}. Switch to that branch first.",
            default => null,
        };
    }

    /** A bill of a closed year stays as it is. A proforma is not in the accounts, so it may still be cancelled. */
    private function refuseClosed(SalesDocument $document): ?RedirectResponse
    {
        $why = match (true) {
            $document->invoice() !== null => $this->hasInvoice($document),
            $document instanceof Invoice && $document->financialYear->isClosed() => "Financial year {$document->financialYear->code} is closed, so {$document->number} can't be changed.",
            default => null,
        };

        return $why ? redirect()->to(DocumentLink::to('show', $document))->with('warning', $why) : null;
    }

    /** Does it, unless the invoice has payments: they would be left without a bill. */
    private function unlessPaid(SalesDocument $document, Closure $do): ?RedirectResponse
    {
        $done = DB::transaction(function () use ($document, $do) {
            $this->settlement->lock($document->party_id);

            return $document instanceof Invoice && $document->received() > 0 ? false : [$do()];
        });

        return $done ? null : redirect()->to(DocumentLink::to('show', $document))->with('warning', "{$document->number} has payments. Cancel its payment receipts first.");
    }

    private function hasInvoice(SalesDocument $document): string
    {
        return "{$document->number} already has invoice {$document->invoice()->number}, so it stays as it is. Cancel that invoice first.";
    }

    private function refuseChange(SalesDocument $document): ?RedirectResponse
    {
        $why = match (true) {
            $document->cancelled_at !== null => "{$document->number} is cancelled. Open it again to make changes.",
            $document->invoice() !== null => $this->hasInvoice($document),
            $document->financialYear->isClosed() => "Financial year {$document->financialYear->code} is closed, so {$document->number} can't be changed.",
            default => null,
        };

        return $why ? redirect()->to(DocumentLink::to('show', $document))->with('warning', $why) : null;
    }

    private function form(SalesDocument $document, Branch $branch, FinancialYear $year, ?Proforma $source = null, ?Domain $domain = null, array $renew = []): View
    {
        return view('billing.form', [
            'document' => $document,
            'branch' => $branch,
            'source' => $source,
            'domain' => $domain,
            'renew' => $renew,
            'canTax' => $year->chargesGst(),
            'customers' => $this->customers($branch, $document)->when($source ?? $domain, fn ($q, $from) => $q->whereKey($from->party_id))->orderByRaw('coalesce(company_name, name)')->get(),
            'accounts' => $this->accounts($branch, $document)->orderBy('name')->get(),
        ]);
    }

    /** Active customers of the branch, plus the one the invoice already has. Inside a customer's page, only that customer. */
    private function customers(Branch $branch, ?SalesDocument $document): Builder
    {
        return Party::where('type', 'customer')->when(DocumentLink::customer(), fn ($q, $inside) => $q->whereKey($inside->id))->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->when($document?->party_id, fn ($w, $id) => $w->orWhere('id', $id)));
    }

    /** Active bank accounts of the branch, plus the one the invoice already has. */
    private function accounts(Branch $branch, ?SalesDocument $document): Builder
    {
        return BankAccount::whereNotIn('type', ['cash', 'card'])->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->whereHas('branches', fn ($b) => $b->whereKey($branch->id)))
            ->when($document?->bank_account_id, fn ($w, $id) => $w->orWhere('id', $id)));
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: FinancialYear} */
    private function validated(Request $request, Branch $branch, ?SalesDocument $document = null, ?Proforma $source = null): array
    {
        $amount = fn (mixed $v) => is_scalar($v) ? str_replace([',', '₹', ' '], '', (string) $v) : '';
        $text = fn (mixed $v) => is_scalar($v) ? (preg_replace('/\s+/', ' ', trim((string) $v)) ?: null) : null;
        $withTax = static::MODEL::taxed() ?? $request->boolean('with_tax');
        $deadline = static::MODEL::DEADLINE[0];

        // Lines nothing was typed in are left out. The others keep their place, so errors show at the right line.
        $lines = collect((array) $request->input('items'))->filter(fn ($l) => is_array($l))->map(fn (array $l) => [
            'description' => $text($l['description'] ?? null),
            'hsn' => $withTax ? $text($l['hsn'] ?? null) : null,
            'quantity' => $amount($l['quantity'] ?? null),
            'unit' => $l['unit'] ?? null,
            'rate' => $amount($l['rate'] ?? null),
            'tax_rate' => $withTax ? $amount($l['tax_rate'] ?? null) : '0',
        ])->reject(fn (array $l) => $l['description'] === null && $l['rate'] === '')->all();

        $request->merge([
            'with_tax' => $withTax,
            'items' => $lines,
            'discount' => $amount($request->input('discount')) ?: '0',
            'message' => trim((string) $request->input('message')) ?: null,
            'notes' => trim((string) $request->input('notes')) ?: null,
        ]);

        $year = null;
        $data = $request->validate([
            'customer' => ['required', 'string'],
            'invoice_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today', function (string $a, string $value, Closure $fail) use ($branch, $document, &$year) {
                $year = $this->yearFor(CarbonImmutable::parse($value), $branch, $document, $fail);
            }],
            $deadline => ['nullable', 'date_format:Y-m-d', 'after_or_equal:invoice_date', 'before:2100-01-01'],
            'with_tax' => ['boolean'],
            'items' => ['required', 'array', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.hsn' => [static::MODEL::taxed() ? 'required' : 'nullable', 'regex:/^(\d{4}|\d{6}|\d{8})$/'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999.99'],
            'items.*.unit' => ['required', Rule::in(array_keys(config('invoice.units')))],
            'items.*.rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'items.*.tax_rate' => ['required', 'numeric', Rule::in(config('invoice.tax_rates'))],
            'discount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'bank_account' => ['nullable', 'string'],
            'message' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'customer.required' => 'Choose the customer.',
            'invoice_date.before_or_equal' => 'The date can\'t be in the future.',
            "{$deadline}.after_or_equal" => 'This must be on or after the invoice date.',
            'items.required' => 'Add at least one item.',
            'items.*.description.required' => 'Enter what this is for.',
            'items.*.hsn.required' => 'Enter the HSN / SAC code.',
            'items.*.hsn.regex' => 'Use 4, 6 or 8 digits.',
            'items.*.quantity.*' => 'Check the quantity.',
            'items.*.rate.*' => 'Check the unit cost.',
            'items.*.unit.*' => 'Choose a unit.',
            'items.*.tax_rate.*' => 'Choose a GST rate.',
        ]);

        $customer = $this->customers($branch, $document ?? $source)->when($source, fn ($q) => $q->whereKey($source->party_id))->firstWhere('uid', $data['customer']);
        $account = empty($data['bank_account']) ? null : $this->accounts($branch, $document ?? $source)->firstWhere('uid', $data['bank_account']);
        $wrong = array_filter([
            'customer' => $customer ? null : 'This customer is not available in this branch.',
            'bank_account' => $account || empty($data['bank_account']) ? null : 'This bank account is not available in this branch.',
            static::MODEL::taxed() ? 'invoice_date' : 'with_tax' => $withTax && ! $year->chargesGst()
                ? "{$branch->name} can't charge GST in {$year->code}.".(static::MODEL::taxed() ? '' : ' Choose Without GST.') : null,
        ]);

        if ($wrong) {
            throw ValidationException::withMessages($wrong);
        }

        $interstate = $withTax && SalesDocument::isInterstate($branch, $customer);
        $sums = array_map(fn (array $l) => InvoiceMath::line($l['quantity'], $l['rate'], $l['tax_rate'], $interstate), array_values($data['items']));
        $total = InvoiceMath::total($sums, $data['discount']);

        if ($total['net'] === 0) {
            throw ValidationException::withMessages($total['discount'] > 0
                ? ['discount' => 'The discount leaves nothing to pay.']
                : ['items' => 'The total is zero. Enter a unit cost.']);
        }
        if ($total['net'] < 0) {
            throw ValidationException::withMessages(['discount' => 'The discount is more than the total.']);
        }

        if ($total['amount'] + $total['tax'] > self::MAX_NET) {
            throw ValidationException::withMessages(['items' => 'The total is too large. Check the quantities and rates.']);
        }

        $items = array_map(fn (array $l, array $sum, int $i) => [
            ...$l, 'position' => $i + 1, 'amount' => InvoiceMath::rupees($sum['amount']), 'tax' => InvoiceMath::rupees($sum['tax']),
        ], array_values($data['items']), $sums, array_keys($sums));

        return [[
            'party_id' => $customer->id,
            'bank_account_id' => $account?->id,
            'invoice_date' => $data['invoice_date'],
            $deadline => $data[$deadline] ?? null,
            'with_tax' => $withTax,
            'interstate' => $interstate,
            ...array_map(InvoiceMath::rupees(...), $total),
            'seller' => Letterhead::seller($branch, $withTax),
            'buyer' => Letterhead::buyer($customer),
            'payment' => $account?->only(['holder', 'account_number', 'ifsc', 'bank_branch', 'bank_name', 'upi_id', 'upi_number'])
                ? ['holder' => $account->holder ?: config('invoice.company')] + $account->only(['account_number', 'ifsc', 'bank_branch', 'bank_name', 'upi_id', 'upi_number'])
                : null,
            'message' => $data['message'],
            'notes' => $data['notes'],
        ], $items, $year];
    }

    /** The open year a date belongs to. An invoice keeps its number, so its date has to stay in the month the number names. */
    private function yearFor(CarbonImmutable $date, Branch $branch, ?SalesDocument $document, Closure $fail): ?FinancialYear
    {
        if ($document && ! $date->isSameMonth($document->invoice_date)) {
            $fail("{$document->number} is a number of {$document->invoice_date->format('F Y')}, so the date has to stay in that month.");

            return null;
        }

        $year = $document?->financialYear ?? FinancialYear::forDate($branch, $date);

        if (! $year) {
            $fail("{$branch->name} has no financial year for this date.");
        } elseif ($year->isClosed()) {
            $fail("Financial year {$year->code} is closed.");
        }

        return $year;
    }
}

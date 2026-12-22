<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinancialYear;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use App\Support\GstCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as LaravelValidator;
use Illuminate\View\View;

/** Financial years of the branch chosen in the top bar. */
class FinancialYearController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log, private readonly CurrentBranch $current) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:financial-years.view', only: ['index', 'show']),
            new Middleware('permission:financial-years.create', only: ['create', 'store']),
            new Middleware('permission:financial-years.update', only: ['edit', 'update']),
            new Middleware('permission:financial-years.delete', only: ['destroy']),
            new Middleware('permission:financial-years.close', only: ['close', 'reopen']),
        ];
    }

    public function index(Request $request): View
    {
        $branch = $this->current->get($request->user());

        return view('admin.financial-years.index', [
            'branch' => $branch,
            'years' => FinancialYear::where('branch_id', $branch?->id)->orderByDesc('starts_on')->paginate(15),
            'missingCurrent' => $branch && FinancialYear::current($branch) === null,
        ]);
    }

    public function show(Request $request, FinancialYear $financialYear): View|RedirectResponse
    {
        return $this->refuseOtherBranch($request, $financialYear) ?? view('admin.financial-years.show', [
            'year' => $financialYear->load('closedBy', 'branch'),
            'periods' => GstCalendar::periods($financialYear),
            'annual' => GstCalendar::annual($financialYear),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $branch = $this->current->get($request->user());

        return $branch
            ? view('admin.financial-years.form', ['year' => $this->suggestion($branch), 'branch' => $branch])
            : redirect()->route('admin.financial-years.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->current->get($request->user());

        // The branch may have been switched in another tab since the form was opened.
        if (! $branch || $request->input('branch') !== $branch->uid) {
            return back()->withInput()->with('warning', 'You switched branch while adding this year. Check the branch, then save again.');
        }

        $year = FinancialYear::create(['branch_id' => $branch->id] + $this->validated($request, $branch));
        $this->log->record('financial_year.created', $request->user(), ['branch' => $branch->code, 'year' => $year->code]);

        return redirect()->route('admin.financial-years.show', $year)->with('success', "Financial year {$year->code} added for {$branch->name}.");
    }

    public function edit(Request $request, FinancialYear $financialYear): View|RedirectResponse
    {
        return $this->refuseChange($request, $financialYear)
            ?? view('admin.financial-years.form', ['year' => $financialYear, 'branch' => $financialYear->branch]);
    }

    public function update(Request $request, FinancialYear $financialYear): RedirectResponse
    {
        if ($refused = $this->refuseChange($request, $financialYear)) {
            return $refused;
        }

        $financialYear->fill($this->validated($request, $financialYear->branch, $financialYear));

        if ($financialYear->isDirty()) {
            $changed = array_keys($financialYear->getDirty());
            $financialYear->save();
            $this->log->record('financial_year.updated', $request->user(), ['branch' => $financialYear->branch->code, 'year' => $financialYear->code, 'fields' => $changed]);
        }

        return redirect()->route('admin.financial-years.show', $financialYear)->with('success', "Financial year {$financialYear->code} updated.");
    }

    public function destroy(Request $request, FinancialYear $financialYear): RedirectResponse
    {
        if ($refused = $this->refuseChange($request, $financialYear)) {
            return $refused;
        }

        if ($financialYear->usedDocuments()) {
            return back()->with('warning', "{$financialYear->code} has invoice numbers in use, so it can't be deleted.");
        }

        $financialYear->delete();
        $this->log->record('financial_year.deleted', $request->user(), ['branch' => $financialYear->branch->code, 'year' => $financialYear->code]);

        return redirect()->route('admin.financial-years.index')->with('success', "Financial year {$financialYear->code} deleted.");
    }

    public function close(Request $request, FinancialYear $financialYear): RedirectResponse
    {
        if ($refused = $this->refuseOtherBranch($request, $financialYear)) {
            return $refused;
        }

        if ($financialYear->status() !== 'ended') {
            return back()->with('warning', $financialYear->isClosed()
                ? "{$financialYear->code} is already closed."
                : "{$financialYear->code} can be closed after {$financialYear->ends_on->format('d M Y')}.");
        }

        $financialYear->forceFill(['closed_at' => now(), 'closed_by' => $request->user()->id])->save();
        $this->log->record('financial_year.closed', $request->user(), ['branch' => $financialYear->branch->code, 'year' => $financialYear->code]);

        return back()->with('success', "Financial year {$financialYear->code} closed.");
    }

    public function reopen(Request $request, FinancialYear $financialYear): RedirectResponse
    {
        if ($refused = $this->refuseOtherBranch($request, $financialYear)) {
            return $refused;
        }

        if ($financialYear->isClosed()) {
            $financialYear->forceFill(['closed_at' => null, 'closed_by' => null])->save();
            $this->log->record('financial_year.reopened', $request->user(), ['branch' => $financialYear->branch->code, 'year' => $financialYear->code]);
        }

        return back()->with('success', "Financial year {$financialYear->code} is open again.");
    }

    private function refuseOtherBranch(Request $request, FinancialYear $year): ?RedirectResponse
    {
        return $year->branch_id === $this->current->get($request->user())?->id
            ? null
            : redirect()->route('admin.financial-years.index')->with('warning', "That year belongs to {$year->branch->name}. Switch to that branch to open it.");
    }

    private function refuseChange(Request $request, FinancialYear $year): ?RedirectResponse
    {
        if ($refused = $this->refuseOtherBranch($request, $year)) {
            return $refused;
        }

        return $year->isClosed()
            ? redirect()->route('admin.financial-years.show', $year)->with('warning', "{$year->code} is closed. Reopen it to make changes.")
            : null;
    }

    /** The year to add next: this one if it's missing, otherwise the one after the latest, with its settings carried over. */
    private function suggestion(Branch $branch): FinancialYear
    {
        $latest = $branch->financialYears()->orderByDesc('ends_on')->first();
        $day = FinancialYear::current($branch) || ($latest && $latest->ends_on->gte(today())) ? $latest->ends_on->addDay() : today();
        [$start, $end] = FinancialYear::boundsFor($day);

        return new FinancialYear([
            'branch_id' => $branch->id,
            'code' => FinancialYear::codeFor($day),
            'starts_on' => $start,
            'ends_on' => $end,
            'files_gst' => $branch->files_gst,
            'gst_scheme' => $latest->gst_scheme ?? 'regular',
            'gst_filing' => $latest->gst_filing ?? 'monthly',
            'e_invoicing' => $latest->e_invoicing ?? false,
        ] + $this->freeCodes($end, $branch, $latest));
    }

    /** Codes other branches use in the year ending on $end. @return array<string, string> code => branch name */
    private function takenCodes(Branch $branch, CarbonImmutable $end): array
    {
        $taken = [];

        foreach (FinancialYear::with('branch')->where('branch_id', '!=', $branch->id)->whereDate('ends_on', $end)->get() as $year) {
            foreach (array_keys(FinancialYear::DOCUMENTS) as $type) {
                $taken[$year->{"{$type}_code"}] = $year->branch->name;
            }
        }

        return $taken;
    }

    /** A code for every type: the ones from $like where nobody else has them, otherwise free ones. @return array<string, string> */
    private function freeCodes(CarbonImmutable $end, Branch $branch, ?FinancialYear $like): array
    {
        $taken = array_map('strval', array_keys($this->takenCodes($branch, $end)));
        $codes = [];

        foreach (array_keys(FinancialYear::DOCUMENTS) as $type) {
            $own = $like?->{"{$type}_code"};
            $codes["{$type}_code"] = $own && ! in_array($own, $taken, true) ? $own : null;
        }

        foreach ($codes as $column => $code) {
            $codes[$column] = $code ?? FinancialYear::freeCode(substr($column, 0, -5), [...$taken, ...array_filter($codes)]);
        }

        return $codes;
    }

    /** The types whose code is in the form: tax invoices are hidden without GST returns. @return list<string> */
    private function shownTypes(Request $request): array
    {
        return array_keys((new FinancialYear(['files_gst' => $request->boolean('files_gst')]))->documents());
    }

    private function validated(Request $request, Branch $branch, ?FinancialYear $year = null): array
    {
        $clean = fn (string $key) => strtoupper(trim((string) $request->input($key)));
        $columns = array_map(fn ($type) => "{$type}_code", $this->shownTypes($request));

        $request->merge([
            'code' => $clean('code'),
            ...array_combine($columns, array_map($clean, $columns)),
            'lut_arn' => $clean('lut_arn') ?: null,
            'previous_turnover' => str_replace([',', '₹', ' '], '', (string) $request->input('previous_turnover')) ?: null,
            'e_invoicing' => $request->boolean('e_invoicing'),
            'files_gst' => $request->boolean('files_gst'),
        ]);

        // Composition dealers file quarterly, can't export under LUT and don't issue e-invoices.
        if ($request->input('gst_scheme') === 'composition') {
            $request->merge(['gst_filing' => 'quarterly', 'e_invoicing' => false, 'lut_arn' => null]);
        }

        $validator = validator($request->all(), [
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/', Rule::unique('financial_years', 'code')->where('branch_id', $branch->id)->ignore($year?->id)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2017-04-01', 'before:2100-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'files_gst' => ['boolean'],
            ...array_fill_keys($columns, ['required', 'string', 'max:2', 'regex:/^[A-Z0-9]+$/']),
            // Without GST returns these are hidden in the form, so they are neither checked nor changed.
            ...$request->boolean('files_gst') ? [
                'gst_scheme' => ['required', Rule::in(array_keys(FinancialYear::SCHEMES))],
                'gst_filing' => ['required', Rule::in(array_keys(FinancialYear::FILINGS))],
                'previous_turnover' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999'],
                'e_invoicing' => ['boolean'],
                'lut_arn' => ['nullable', 'regex:/^[A-Z0-9]{15}$/'],
            ] : [],
        ], [
            'code.regex' => 'Use letters, numbers and dashes, like 2026-27.',
            'code.unique' => 'This branch already has a year with this FY code.',
            'starts_on.after_or_equal' => 'GST began in 2017, so the year must start on or after 1 April 2017.',
            'lut_arn.regex' => 'The LUT number (ARN) has 15 letters and numbers.',
            ...array_fill_keys(array_map(fn ($c) => "{$c}.regex", $columns), 'Use letters and numbers only.'),
        ], [
            'code' => 'FY code', 'starts_on' => 'start date', 'ends_on' => 'end date', 'gst_scheme' => 'GST scheme',
            ...array_fill_keys($columns, 'code'), 'gst_filing' => 'GST filing', 'previous_turnover' => 'turnover',
        ]);

        $validator->after(fn (LaravelValidator $v) => $this->checkYear($v, $request, $branch, $year));

        $data = $validator->validate();

        // The tax invoice code is hidden without GST returns. It keeps its value, or gets a free one, ready for when GST is switched on.
        if (! in_array('tax_code', $columns, true)) {
            $wanted = (new FinancialYear($data))->fill(['tax_code' => in_array($year?->tax_code, $data, true) ? null : $year?->tax_code]);
            $data['tax_code'] = $this->freeCodes(CarbonImmutable::parse($data['ends_on']), $branch, $wanted)['tax_code'];
        }

        return $data;
    }

    /** Rules that need more than one field, checked only once each field is valid by itself. */
    private function checkYear(LaravelValidator $v, Request $request, Branch $branch, ?FinancialYear $year): void
    {
        $errors = $v->errors();

        if ($year) {
            $this->checkInUse($errors, $request, $year);
        }

        if (! $errors->hasAny(['starts_on', 'ends_on'])) {
            $start = CarbonImmutable::parse($request->input('starts_on'));
            $end = CarbonImmutable::parse($request->input('ends_on'));

            if (! $end->isSameDay(FinancialYear::boundsFor($start)[1])) {
                $errors->add('ends_on', 'For this start date the year must end on '.FinancialYear::boundsFor($start)[1]->format('d M Y').'.');
            } elseif ($clash = $branch->financialYears()->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->when($year, fn ($q) => $q->whereKeyNot($year->id))->first()) {
                $errors->add('starts_on', "These dates overlap with {$clash->code}.");
            }

            $this->checkCodes($errors, $request, $this->takenCodes($branch, $end));
        }

        if ($request->boolean('files_gst') && $request->input('gst_scheme') === 'regular' && $request->input('gst_filing') === 'quarterly'
            && ! $errors->has('previous_turnover') && (float) $request->input('previous_turnover') > FinancialYear::QUARTERLY_LIMIT) {
            $errors->add('gst_filing', 'Quarterly filing is only allowed up to ₹5 crore turnover. Choose monthly.');
        }
    }

    /** Numbers already given out are made of the year and its code, so those stay as they are. */
    private function checkInUse(MessageBag $errors, Request $request, FinancialYear $year): void
    {
        $used = $year->usedDocuments();

        if (! $used) {
            return;
        }

        foreach (['starts_on', 'ends_on'] as $date) {
            if (! $errors->has($date) && $request->input($date) !== $year->{$date}->format('Y-m-d')) {
                $errors->add($date, 'This year already has invoices, so its dates can\'t change.');
            }
        }

        foreach ($used as $type) {
            // Without GST the tax code isn't asked for: it stays, and no other type may take it.
            if (! in_array($type, $this->shownTypes($request), true)) {
                foreach ($this->shownTypes($request) as $other) {
                    if ($request->input("{$other}_code") === $year->{"{$type}_code"}) {
                        $errors->add("{$other}_code", FinancialYear::DOCUMENTS[$type]['label']."s already use {$year->{"{$type}_code"}} this year.");
                    }
                }
            } elseif (! $errors->has("{$type}_code") && $request->input("{$type}_code") !== $year->{"{$type}_code"}) {
                $errors->add("{$type}_code", FinancialYear::DOCUMENTS[$type]['label']."s already use {$year->{"{$type}_code"}} this year.");
            }
        }
    }

    /** One code for two things would give two documents the same number. @param  array<string, string>  $taken */
    private function checkCodes(MessageBag $errors, Request $request, array $taken): void
    {
        $seen = [];

        foreach ($this->shownTypes($request) as $type) {
            $code = $request->input("{$type}_code");

            if ($errors->has("{$type}_code")) {
                continue;
            }

            if (isset($taken[$code])) {
                $errors->add("{$type}_code", "{$taken[$code]} already uses {$code} this year. Choose another code.");
            } elseif (isset($seen[$code])) {
                $errors->add("{$type}_code", "{$code} is already used for ".FinancialYear::DOCUMENTS[$seen[$code]]['label'].'. Choose another code.');
            }

            $seen[$code] ??= $type;
        }
    }
}

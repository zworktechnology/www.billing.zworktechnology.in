<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\GstFiling;
use App\Services\CurrentBranch;
use App\Support\GstRegistration;
use App\Support\GstReturn;
use App\Support\GstSheets;
use App\Support\GstWorkbook;
use App\Support\Letterhead;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What to enter on the GST portal for each period, and which returns were filed. */
class GstController extends Controller implements HasMiddleware
{
    /** address => [label, icon]. */
    public const TABS = [
        'returns' => ['Returns', 'ri-calendar-check-line'],
        'gstr-1' => ['GSTR-1 (sales)', 'ri-bill-line'],
        'purchases' => ['Purchases', 'ri-shopping-bag-3-line'],
        'gstr-3b' => ['GSTR-3B (tax to pay)', 'ri-calculator-line'],
    ];

    public function __construct(private readonly CurrentBranch $current) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:gst.view'), new Middleware('permission:gst.update', only: ['edit', 'store', 'destroy'])];
    }

    public function index(Request $request, string $tab = 'returns'): View|RedirectResponse
    {
        [$registration, $period] = $this->chosen($request);

        if (! $registration || ! $period) {
            return view('gst.none');
        }

        // Composition dealers charge no GST and claim none, so they only have the dates of their returns.
        $composition = $period['year']->isComposition();

        if ($composition && $tab !== 'returns') {
            return redirect()->route('gst.index', $this->keep($registration, $period));
        }

        $return = new GstReturn($registration, $period['from'], $period['to']);
        $returns = $registration->returns($period['year']);
        $branch = $registration->branches->first();
        $filed = GstFiling::of($registration->gstin)->where('period', $period['period']);

        return view('gst.index', [
            'tab' => $tab,
            'tabs' => $composition ? array_slice(self::TABS, 0, 1) : self::TABS,
            'registrations' => GstRegistration::all(),
            'registration' => $registration,
            'period' => $period,
            'composition' => $composition,
            'return' => $return,
            'returns' => $returns,
            'next' => collect($returns)->flatMap(fn ($p) => array_map(fn ($r) => $r + ['label' => $p['label']], $p['returns']))->filter(fn ($r) => ! $r['filing'] && $r['due']->gte(today()))->sortBy('due')->first(),
            'checks' => $composition ? [] : $return->checks($filed),
            'keep' => $this->keep($registration, $period),
            'withoutGst' => $tab === 'purchases' ? Expense::whereIn('branch_id', $registration->branches->pluck('id'))->whereNotIn('type', Expense::WITHOUT_GST)->whereNull('gst_amount')
                ->whereDate('expense_date', '>=', $period['from'])->whereDate('expense_date', '<=', $period['to'])->count() : 0,
            'seller' => Letterhead::seller($branch, true),
        ]);
    }

    /** One table as a CSV file, which Excel opens. */
    public function download(Request $request, string $sheet): StreamedResponse
    {
        [$registration, $period] = $this->chosen($request);
        abort_if(! $registration || ! $period || $period['year']->isComposition(), 404);

        $rows = (new GstSheets(new GstReturn($registration, $period['from'], $period['to'])))->rows($sheet);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads it as UTF-8

            foreach ($rows as $row) {
                // Excel would run a text that starts like a formula.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), escape: '');
            }

            fclose($out);
        }, "GST {$period['period']} ".GstSheets::ALL[$sheet].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Sales and purchases of the period in one Excel file, for the accountant. */
    public function excel(Request $request): BinaryFileResponse
    {
        [$registration, $period] = $this->chosen($request);
        abort_if(! $registration || ! $period || $period['year']->isComposition(), 404);

        $book = new GstWorkbook(new GstReturn($registration, $period['from'], $period['to']), $period['label']);

        // A quarter has a long dash in its name, which not every system takes.
        return response()->download($book->save(), str_replace('–', '-', $period['label']).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** The form to mark a return as filed, or to change what was entered. */
    public function edit(Request $request): View
    {
        [$registration, $group, $return] = $this->chosenReturn($request);

        return view('gst.filing', [
            'registration' => $registration, 'group' => $group, 'return' => $return,
            'filing' => $return['filing'] ?? new GstFiling(['filed_on' => today()]),
            'suggested' => $this->toPay($registration, $group, $return),
            'back' => $this->back($registration, $group),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$registration, $group, $return] = $this->chosenReturn($request);
        $first = ($return['after'] ?? $group['to'])->addDay();

        $request->merge([
            'arn' => is_string($v = $request->input('arn')) ? (strtoupper(preg_replace('/\s+/', '', $v)) ?: null) : null,
            'tax_paid' => is_scalar($v = $request->input('tax_paid')) ? (str_replace([',', '₹', ' '], '', (string) $v)) : null,
        ]);
        $data = $request->validate([
            'filed_on' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today', fn (string $a, string $v, Closure $fail) => $v < $first->format('Y-m-d') ? $fail('This return can\'t be filed before '.$first->format('d M Y').'.') : null],
            'arn' => ['nullable', 'regex:/^[A-Z0-9]{15}$/'],
            'tax_paid' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
        ], [
            'filed_on.before_or_equal' => 'The date can\'t be in the future.',
            'filed_on.*' => 'Choose the date.',
            'arn.*' => 'The ARN has 15 letters and digits.',
            'tax_paid.*' => 'Enter an amount, with at most 2 decimals.',
        ]);

        $filing = GstFiling::firstOrNew(['gstin' => $registration->gstin, 'period' => $group['period'], 'name' => $return['name']]);
        $isNew = ! $filing->exists;
        $filing->fill(['filed_on' => $data['filed_on'], 'arn' => $data['arn'] ?? null, 'tax_paid' => $data['tax_paid'] ?? null]);

        if ($isNew) {
            $filing->forceFill(['created_by' => $request->user()->id]);
            $filing->figures = in_array($return['name'], ['GSTR-1', 'GSTR-3B'], true) ? (new GstReturn($registration, $group['from'], $group['to']))->figures() : null;
        }

        $filing->save();

        return redirect($this->back($registration, $group))->with('success', "{$return['name']} for {$group['label']} is ".($isNew ? 'marked as filed.' : 'updated.'));
    }

    public function destroy(GstFiling $filing): RedirectResponse
    {
        $filing->delete();
        $registration = GstRegistration::all()->firstWhere('gstin', $filing->gstin);

        return redirect()->route('gst.index', array_filter(['branch' => $registration?->key(), 'period' => $filing->period]))->with('success', "{$filing->name} is not marked as filed anymore.");
    }

    /* ---------------------------------------------------------------- */

    /** The GSTIN and period of the address, or the ones to start with. @return array{0: GstRegistration|null, 1: array<string, mixed>|null} */
    private function chosen(Request $request): array
    {
        $all = GstRegistration::all();
        $uid = $request->input('branch');
        $registration = $all->first(fn ($r) => is_string($uid) && $r->branches->contains('uid', $uid))
            ?? $all->first(fn ($r) => $r->has($this->current->get($request->user()))) ?? $all->first();

        if (! $registration) {
            return [null, null];
        }

        $periods = $registration->periods();
        $period = $request->input('period');

        // The code of a whole year opens its last period.
        return [$registration, (is_string($period) ? $periods->get($period) ?? $periods->first(fn ($p) => $p['year']->code === $period) : null) ?? $periods->get((string) $registration->currentPeriod())];
    }

    /** One return that can be filed already. @return array{0: GstRegistration, 1: array<string, mixed>, 2: array<string, mixed>} */
    private function chosenReturn(Request $request): array
    {
        [$registration, $period] = $this->chosen($request);
        abort_unless($registration && $period && is_string($request->input('period')) && is_string($request->input('return')), 404);

        $group = collect($registration->returns($period['year']))->firstWhere('period', $request->input('period'));
        $return = collect($group['returns'] ?? [])->firstWhere('name', $request->input('return'));
        abort_unless($return && $return['open'], 404);

        return [$registration, $group + ['from' => $period['from'], 'to' => $period['year']->code === $group['period'] ? $period['year']->ends_on : $period['to']], $return];
    }

    private function toPay(GstRegistration $registration, array $group, array $return): ?float
    {
        return $return['name'] === 'GSTR-3B' ? (new GstReturn($registration, $group['from'], $group['to']))->payment()['total'] : null;
    }

    /** @return array<string, string> */
    private function keep(GstRegistration $registration, array $period): array
    {
        return ['branch' => $registration->key(), 'period' => $period['period']];
    }

    private function back(GstRegistration $registration, array $group): string
    {
        return route('gst.index', $this->keep($registration, $group));
    }
}

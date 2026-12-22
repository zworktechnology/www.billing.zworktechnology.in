<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\CurrentBranch;
use App\Support\Letterhead;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** Which customers bring in the most, cost the most and pay the fastest, and which vendors are paid the most. */
class PerformanceController extends Controller implements HasMiddleware
{
    /** What customers can be sorted by: key => [name, lowest first]. */
    public const SORTS = [
        'profit' => ['Most profit', false], 'collected' => ['Paid the most', false], 'billed' => ['Billed the most', false], 'spent' => ['Spent the most on', false],
        'due' => ['Owes the most', false], 'fast' => ['Pays the fastest', true], 'slow' => ['Pays the slowest', false], 'loss' => ['Least profit', true],
    ];

    public static function middleware(): array
    {
        return [new Middleware('permission:reports.performance')];
    }

    public function index(Request $request, CurrentBranch $current): View
    {
        $branch = is_string($uid = $request->query('branch')) ? Branch::firstWhere('uid', $uid) : null;
        $sender = $branch ?? $current->get($request->user());
        $performance = new Performance($period = Period::fromRequest($request), $branch);
        $tab = $request->query('tab') === 'vendors' ? 'vendors' : 'customers';
        $customers = $performance->customers();
        $sort = is_string($s = $request->query('sort')) && isset(self::SORTS[$s]) ? $s : 'profit';
        $by = ['fast' => 'days', 'slow' => 'days', 'loss' => 'profit'][$sort] ?? $sort;

        return view('performance.index', [
            'period' => $period,
            'branch' => $branch,
            'branches' => Branch::orderBy('name')->get(['id', 'uid', 'name']),
            'tab' => $tab,
            'sort' => $sort,
            'all' => $customers,
            // Customers without a value, such as days when nothing was paid yet, come last.
            'customers' => $customers->sort(fn ($a, $b) => [$a[$by] === null, self::SORTS[$sort][1] ? $a[$by] : -$a[$by], $a['party']->displayName()] <=> [$b[$by] === null, self::SORTS[$sort][1] ? $b[$by] : -$b[$by], $b['party']->displayName()])->values(),
            'vendors' => $performance->vendors()->values(),
            'totals' => $performance->totals($customers),
            'seller' => $sender ? Letterhead::seller($sender, false) : null,
        ]);
    }
}

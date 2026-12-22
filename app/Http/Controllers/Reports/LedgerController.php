<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Party;
use App\Services\CurrentBranch;
use App\Support\Ledger;
use App\Support\Letterhead;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** The ledger book: the balance of every customer, or every invoice and payment of one. Both can be printed and downloaded. */
class LedgerController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:reports.ledger')];
    }

    public function index(Request $request, CurrentBranch $current): View
    {
        $period = Period::fromRequest($request);
        $party = is_string($uid = $request->query('customer')) ? Party::withTrashed()->where('type', 'customer')->firstWhere('uid', $uid) : null;
        $branch = is_string($uid = $request->query('branch')) ? Branch::firstWhere('uid', $uid) : null;
        $sender = $branch ?? $current->get($request->user());

        return view('ledger.index', [
            'period' => $period,
            'party' => $party,
            'branch' => $branch,
            'ledger' => $party ? new Ledger($party, $period->from, $period->to, $branch) : null,
            'rows' => $party ? null : Ledger::customers($period, $branch),
            'seller' => $sender ? Letterhead::seller($sender, false) : null,
            'customers' => Party::withTrashed()->where('type', 'customer')->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $party?->id))
                ->orderByRaw('coalesce(company_name, name)')->get(['id', 'uid', 'type', 'number', 'name', 'company_name', 'mobile', 'city']),
            'branches' => Branch::orderBy('name')->get(['id', 'uid', 'name']),
        ]);
    }
}

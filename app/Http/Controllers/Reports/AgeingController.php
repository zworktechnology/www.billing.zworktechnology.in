<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Party;
use App\Services\CurrentBranch;
use App\Support\Ageing;
use App\Support\Letterhead;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** Who owes how much, and for how long; or the unpaid invoices of one customer. Both can be printed and downloaded. */
class AgeingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:reports.ageing')];
    }

    public function index(Request $request, CurrentBranch $current): View
    {
        $party = is_string($uid = $request->query('customer')) ? Party::withTrashed()->where('type', 'customer')->firstWhere('uid', $uid) : null;
        $branch = is_string($uid = $request->query('branch')) ? Branch::firstWhere('uid', $uid) : null;
        $sender = $branch ?? $current->get($request->user());
        $date = Period::day($request->query('date')) ?? CarbonImmutable::today();

        return view('ageing.index', [
            'party' => $party,
            'branch' => $branch,
            'date' => $date,
            'ageing' => new Ageing($date, $branch, $party),
            'seller' => $sender ? Letterhead::seller($sender, false) : null,
            'customers' => Party::withTrashed()->where('type', 'customer')
                ->where(fn ($q) => $q->whereIn('id', Bill::query()->select('party_id'))->orWhereNotNull('old_balance')->orWhere('id', $party?->id))
                ->orderByRaw('coalesce(company_name, name)')->get(['id', 'uid', 'type', 'number', 'name', 'company_name', 'mobile', 'city']),
            'branches' => Branch::orderBy('name')->get(['id', 'uid', 'name']),
        ]);
    }
}

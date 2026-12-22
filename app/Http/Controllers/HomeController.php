<?php

namespace App\Http\Controllers;

use App\Services\CurrentBranch;
use App\Support\Dashboard;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Shows this month in every branch, unless the address says otherwise. */
    public function index(Request $request, CurrentBranch $current): View
    {
        $user = $request->user();
        $branch = $current->get($user);
        $only = $request->query('branch') === 'this' ? $branch : null;
        $period = Period::fromRequest($request, today()->format('Y-m'));

        return view('home', [
            'user' => $user,
            'branch' => $branch,
            'only' => $only,
            'severalBranches' => $current->available($user)->count() > 1,
            'period' => $period,
            'dashboard' => new Dashboard($user, $period, $only),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\Auth\AuthLogger;
use App\Services\CurrentBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BranchSwitchController extends Controller
{
    public function __invoke(Request $request, CurrentBranch $current, AuthLogger $log): RedirectResponse
    {
        $data = $request->validate(['branch' => ['required', 'string']]);
        $user = $request->user();

        $branch = $current->available($user)->firstWhere('uid', $data['branch']);

        if (! $branch) {
            return back()->with('warning', 'That branch is not available.');
        }

        $branch = Branch::find($branch->id);
        $current->switch($user, $branch);
        $log->record('branch.switched', $user, ['branch' => $branch->code]);

        return $this->backTo($request)->with('success', "Switched to {$branch->name}.");
    }

    /** Return to the page the user came from, but only within this app. */
    private function backTo(Request $request): RedirectResponse
    {
        $previous = url()->previous();

        // A year's own pages belong to the old branch, so show the new branch's years instead.
        if (Str::startsWith($previous, route('admin.financial-years.index').'/')) {
            return redirect()->route('admin.financial-years.index');
        }

        return Str::startsWith($previous, url('/').'/') && ! Str::contains($previous, ['/edit', '/create'])
            ? redirect()->to($previous)
            : redirect()->route('home');
    }
}

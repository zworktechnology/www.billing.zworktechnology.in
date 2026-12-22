<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The branch a user is working in. Their saved choice is used while that
 * branch is active; otherwise it falls back to the first active branch.
 * Resolved once per request.
 */
class CurrentBranch
{
    private ?Branch $resolved = null;

    private bool $done = false;

    /** Branches the user may switch to. */
    public function available(User $user): Collection
    {
        return Branch::where('is_active', true)->orderBy('name')->get(['id', 'uid', 'name', 'code', 'city']);
    }

    public function get(User $user): ?Branch
    {
        if ($this->done) {
            return $this->resolved;
        }

        $this->done = true;

        $saved = $user->current_branch_id
            ? Branch::where('is_active', true)->find($user->current_branch_id)
            : null;

        return $this->resolved = $saved ?? Branch::where('is_active', true)->orderBy('name')->first();
    }

    public function switch(User $user, Branch $branch): void
    {
        $user->forceFill(['current_branch_id' => $branch->id])->save();
        $this->resolved = $branch;
        $this->done = true;
    }

    /**
     * Whether a list shows every branch: when asked for, or when this branch has nothing in it but
     * another one has. Otherwise records of another branch would look lost.
     *
     * @param  class-string<Model>  $model
     */
    public function listsAll(Request $request, ?Branch $branch, string $model): bool
    {
        return match ($request->query('branch')) {
            'all' => true,
            'this' => false,
            default => $branch !== null && $model::query()->where('branch_id', $branch->id)->doesntExist() && $model::query()->exists(),
        };
    }
}

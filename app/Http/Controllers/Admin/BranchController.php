<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Domain;
use App\Services\Auth\AuthLogger;
use App\Services\Signatures;
use App\Support\Gstin;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log, private readonly Signatures $signatures) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:branches.view', only: ['index']),
            new Middleware('permission:branches.create', only: ['create', 'store']),
            new Middleware('permission:branches.update', only: ['edit', 'update']),
            new Middleware('permission:branches.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');

        $branches = Branch::query()
            ->search($request->query('q'))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.branches.index', [
            'branches' => $branches,
            'counts' => ['all' => Branch::count(), 'active' => Branch::where('is_active', true)->count()],
        ]);
    }

    public function create(): View
    {
        return view('admin.branches.form', ['branch' => new Branch(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = Branch::create($this->validated($request));
        $this->log->record('branch.created', $request->user(), ['branch' => $branch->code]);

        return redirect()->route('admin.branches.index')->with('success', "Branch {$branch->name} created.");
    }

    public function edit(Branch $branch): View
    {
        return view('admin.branches.form', ['branch' => $branch]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $branch->fill($this->validated($request, $branch));

        if ($branch->isDirty()) {
            $changed = array_keys($branch->getDirty());
            $years = 0;

            DB::transaction(function () use ($branch, &$years) {
                $branch->save();

                // The current and coming years follow the branch; years that have ended stay as they were.
                if ($branch->wasChanged('files_gst')) {
                    $years = $branch->financialYears()->whereNull('closed_at')->whereDate('ends_on', '>=', today())
                        ->where('files_gst', ! $branch->files_gst)->update(['files_gst' => $branch->files_gst]);
                }
            });

            $this->log->record('branch.updated', $request->user(), ['branch' => $branch->code, 'fields' => $changed]);

            if ($years > 0) {
                return redirect()->route('admin.branches.index')->with('success', "Branch {$branch->name} updated. Its financial years ".($branch->files_gst ? 'now have GST returns.' : 'no longer have GST returns.'));
            }
        }

        return redirect()->route('admin.branches.index')->with('success', "Branch {$branch->name} updated.");
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        if ($branch->financialYears()->exists()) {
            return back()->with('warning', "{$branch->name} has financial years, so it can't be deleted. Make it inactive instead.");
        }

        if ($branch->parties()->exists()) {
            return back()->with('warning', "{$branch->name} has customers or vendors, so it can't be deleted. Make it inactive instead.");
        }

        if ($branch->bankAccounts()->exists() || $branch->bankEntries()->exists()) {
            return back()->with('warning', "{$branch->name} has bank accounts or transactions, so it can't be deleted. Make it inactive instead.");
        }

        if (Domain::whereBelongsTo($branch)->exists()) {
            return back()->with('warning', "{$branch->name} has domains, so it can't be deleted. Make it inactive instead.");
        }

        $branch->delete();
        $this->log->record('branch.deleted', $request->user(), ['branch' => $branch->code]);

        return redirect()->route('admin.branches.index')->with('success', "Branch {$branch->name} deleted.");
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'gstin' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('gstin'))) ?: null,
            'email' => mb_strtolower(trim((string) $request->input('email'))) ?: null,
            'is_active' => $request->boolean('is_active'),
            'files_gst' => $request->boolean('files_gst'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique('branches', 'code')->ignore($branch?->id)],
            'gstin' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($request) {
                if (! Gstin::isValid($value)) {
                    $fail('This GSTIN is not valid. Check it against your GST certificate.');

                    return;
                }

                $code = Gstin::stateCode((string) $request->input('state'));

                if ($code !== null && $code !== substr($value, 0, 2)) {
                    $fail('This GSTIN is for '.Gstin::state($value).', but the branch state is '.Gstin::STATES[$code].'.');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s-]{5,14}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
            'pincode' => ['nullable', 'digits:6'],
            'is_active' => ['boolean'],
            'files_gst' => ['boolean'],
            'signature' => ['bail', 'nullable', 'file', 'max:2048', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=5000,max_height=3500'],
        ], [
            'signature.*' => 'Use a JPG, PNG or WebP picture smaller than 2 MB.',
            'code.regex' => 'Use capital letters, numbers, dashes or underscores.',
            'phone.regex' => 'Enter a valid phone number.',
        ]);

        // Old pictures are kept: invoices already made still print them.
        unset($data['signature']);
        if ($request->hasFile('signature')) {
            $data['signature'] = $this->signatures->save($request->file('signature'))
                ?? throw ValidationException::withMessages(['signature' => 'This picture could not be read. Try another one.']);
        } elseif ($request->boolean('remove_signature')) {
            $data['signature'] = null;
        }

        // The GSTIN already says which state it is.
        if ($data['gstin'] && blank($data['state'] ?? null)) {
            $data['state'] = Gstin::state($data['gstin']);
        }

        return $data;
    }
}

@extends('layouts.app')

@section('title', 'Bank accounts')
@section('subtitle', $everywhere ? 'All branches.' : ($branch ? 'Used in ' . $branch->name . '.' : 'Add a branch first.'))

@section('actions')
    @if ($branch)
        <div class="d-flex gap-2">
            @if ($accounts->contains('is_active', true))
                @can('bank-entries.create')
                    <a href="{{ route('bank-entries.create') }}" class="btn btn-outline"><i class="ri-add-line"></i> New entry</a>
                @endcan
            @endif
            @can('banks.create')
                <a href="{{ route('banks.create') }}" class="btn btn-primary"><i class="ri-bank-line"></i> New account</a>
            @endcan
        </div>
    @endif
@endsection

@php use App\Support\Money; @endphp

@section('content')
    @if ($accounts->isNotEmpty())
        <dl class="panel statement statement--3">
            <div>
                <dt>Total balance</dt>
                <dd class="statement__value money {{ $total < 0 ? 'is-minus' : '' }}">{{ Money::inr($total) }}</dd>
                <dd class="statement__hint">{{ $accounts->count() }} {{ Str::plural('account', $accounts->count()) }}</dd>
            </div>
            <div>
                <dt>Money in</dt>
                <dd class="statement__value money">{{ Money::inr($month['in']) }}</dd>
                <dd class="statement__hint">{{ today()->format('F') }}, without transfers</dd>
            </div>
            <div>
                <dt>Money out</dt>
                <dd class="statement__value money">{{ Money::inr($month['out']) }}</dd>
                <dd class="statement__hint">{{ today()->format('F') }}, without transfers</dd>
            </div>
        </dl>
    @endif

    <section class="panel">
        <div class="toolbar">
            <nav class="seg" aria-label="Filter by branch">
                <a href="{{ route('banks.index') }}" class="{{ $everywhere ? '' : 'is-active' }}">This branch</a>
                <a href="{{ route('banks.index', ['branch' => 'all']) }}" class="{{ $everywhere ? 'is-active' : '' }}">All branches</a>
            </nav>
        </div>

        @if ($accounts->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-bank-line" aria-hidden="true"></i>
                <strong>No bank accounts yet</strong>
                <span>{{ $everywhere || ! $branch ? 'Add your first one.' : "Add one for {$branch->name}, or look in All branches." }}</span>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Account</th>
                            <th scope="col">Bank</th>
                            <th scope="col">Branches</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="num">Balance</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td>
                                    <a href="{{ route('banks.show', $account) }}" class="cell-title">{{ $account->name }}</a>
                                    <span class="cell-sub">{{ \App\Models\BankAccount::TYPES[$account->type] }}</span>
                                </td>
                                <td>
                                    @if ($account->bank_name)
                                        <span class="cell-title">{{ $account->bank_name }}</span>
                                        <span class="cell-sub">{{ $account->maskedNumber() }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="party-branches">
                                        @foreach ($account->branches->take(3) as $b) <span class="code-tag" title="{{ $b->name }}">{{ $b->code }}</span> @endforeach
                                        @if ($account->branches->count() > 3) <span class="text-muted">+{{ $account->branches->count() - 3 }}</span> @endif
                                    </span>
                                </td>
                                <td><span class="chip {{ $account->is_active ? 'chip--ok' : 'chip--muted' }}">{{ $account->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="num"><strong class="money {{ $account->balance() < 0 ? 'is-minus' : '' }}">{{ Money::inr($account->balance()) }}</strong>
                                    @if ($cards->get($account->id)?->due > 0) <span class="cell-sub text-nowrap">{{ Money::inr($cards[$account->id]->due) }} bill to pay</span> @endif
                                </td>
                                <td class="actions">
                                    @can('banks.update')
                                        <a href="{{ route('banks.edit', $account) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $account->name }}"><i class="ri-pencil-line"></i></a>
                                    @endcan
                                    @can('banks.delete')
                                        <form method="POST" action="{{ route('banks.destroy', $account) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $account->name }}"
                                                data-confirm="Delete {{ $account->name }}?" data-confirm-note="This can't be undone." data-confirm-yes="Delete account"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection

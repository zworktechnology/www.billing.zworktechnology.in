@extends('layouts.app')

@use('App\Models\Domain')

@section('title', $domain->name)
@section('subtitle', $domain->party->displayName() . ', ' . $domain->branch->name)

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('domains.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All domains</a>
        @can('domains.update') <a href="{{ route('domains.edit', $domain) }}" class="btn btn-outline"><i class="ri-pencil-line"></i> Edit</a> @endcan
    </div>
@endsection

@php
    $services = $domain->services();
    $ticked = $toBill ?: (count($services) === 1 ? $services : []);
@endphp

@section('content')
    @unless ($domain->is_active) <div class="alert alert-warning">Reminders are off, because this customer stopped renewing with you.</div> @endunless

    <div class="party-grid">
        <div>
            <section class="panel mb-4">
                <div class="panel__head"><h2 class="panel__title">Next renewals</h2></div>
                <div class="panel__body">
                    <ul class="rows">
                        @foreach ($services as $service)
                            <li>
                                <span class="tone tone--{{ in_array($service, $toBill, true) ? ($domain->daysLeft($service) < 0 ? 'danger' : 'warn') : 'muted' }}" aria-hidden="true"><i class="{{ $service === 'domain' ? 'ri-global-line' : 'ri-server-line' }}"></i></span>
                                <div class="rows__main"><strong class="cell-title">{{ Domain::SERVICES[$service] }}</strong><span class="cell-sub">Every year on {{ $domain->nextDue($service)->format('d F') }}</span></div>
                                <div class="dash-side">@include('domains.when')</div>
                                @can('domains.update')
                                    @if (in_array($service, $toBill, true))
                                        <form method="POST" action="{{ route('domains.mark', $domain) }}">
                                            @csrf
                                            <input type="hidden" name="service" value="{{ $service }}">
                                            <input type="hidden" name="due" value="{{ $domain->nextDue($service)->format('Y-m-d') }}">
                                            <button type="submit" class="btn btn-outline btn-sm" data-confirm="Mark this {{ $service }} renewal as billed?" data-confirm-note="Use this when it was billed outside this software. The reminder goes away until next year." data-confirm-yes="Mark as billed">Already billed</button>
                                        </form>
                                    @endif
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Billed renewals</h2></div>
                @if ($domain->bills->isEmpty())
                    <div class="panel__body"><div class="empty"><i class="ri-bill-line" aria-hidden="true"></i>Bills for renewals will be listed here.</div></div>
                @else
                    <div class="table-responsive mt-3">
                        <table class="data-table data-table--tight">
                            <thead><tr><th scope="col">Renewal</th><th scope="col">Date</th><th scope="col">Bill</th><th scope="col">Made by</th><th scope="col" class="actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($domain->bills as $bill)
                                    @php($document = $bill->document())
                                    <tr>
                                        <td><span class="cell-title">{{ Domain::SERVICES[$bill->service] }}</span></td>
                                        <td class="text-nowrap">{{ $bill->due_date->format('d M Y') }}</td>
                                        <td>
                                            @if ($document)
                                                @can($document::MODULE . '.view') <a href="{{ route($document::MODULE . '.show', $document) }}">{{ $document->number }}</a> @else {{ $document->number }} @endcan
                                                @if ($document->cancelled_at) <span class="chip chip--muted">Cancelled</span> @endif
                                            @else
                                                {{ $bill->byHand() ? 'Marked by hand' : 'Deleted' }}
                                            @endif
                                        </td>
                                        <td>{{ $bill->creator?->name ?? '—' }}</td>
                                        <td class="actions">
                                            @if ($bill->byHand())
                                                @can('domains.update')
                                                    <form method="POST" action="{{ route('domains.unmark', [$domain, $bill]) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="icon-btn-sm" title="Undo" aria-label="Undo, bill it again"><i class="ri-arrow-go-back-line"></i></button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div>
            @if ($types && $domain->is_active)
                <section class="panel mb-4">
                    <div class="panel__head"><h2 class="panel__title">Make the bill</h2></div>
                    <form method="GET" action="{{ route('domains.bill', $domain) }}" class="fields party-form">
                        <div class="f-1 choice-grid">
                            @foreach ($services as $service)
                                <label class="choice">
                                    <input type="checkbox" name="services[]" value="{{ $service }}" @checked(in_array($service, $ticked, true))>
                                    <span><strong>{{ Domain::SERVICES[$service] }}</strong><small>Renews {{ $domain->nextDue($service)->format('d M Y') }}</small></span>
                                </label>
                            @endforeach
                        </div>
                        <div class="f-1">
                            <label for="type" class="form-label">Bill</label>
                            <select id="type" name="type" class="form-select">
                                @foreach ($types as $module => $label) <option value="{{ $module }}">{{ $label }}</option> @endforeach
                            </select>
                        </div>
                        <div class="f-1"><button type="submit" class="btn btn-primary w-100"><i class="ri-bill-line"></i> Make bill</button></div>
                    </form>
                </section>
            @endif

            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Customer</h2></div>
                <dl class="facts">
                    <div><dt>Name</dt><dd>@can('customers.view') <a href="{{ route('customers.show', $domain->party) }}">{{ $domain->party->displayName() }}</a> @else {{ $domain->party->displayName() }} @endcan</dd></div>
                    @if ($domain->party->mobile) <div><dt>Mobile</dt><dd>{{ $domain->party->mobile }}</dd></div> @endif
                    @if ($domain->party->email) <div><dt>Email</dt><dd>{{ $domain->party->email }}</dd></div> @endif
                    @if ($domain->notes) <div class="is-wide"><dt>Notes</dt><dd style="white-space: pre-line">{{ $domain->notes }}</dd></div> @endif
                </dl>
            </section>
        </div>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Financial years')
@section('subtitle', $branch ? 'Years of ' . $branch->name . '. Every branch has its own.' : 'Every branch has its own years.')

@section('actions')
    @if ($branch)
        @can('financial-years.create')
            <a href="{{ route('admin.financial-years.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New year</a>
        @endcan
    @endif
@endsection

@section('content')
    @if ($missingCurrent && $years->isNotEmpty())
        <div class="alert alert-warning">Today's financial year, {{ \App\Models\FinancialYear::codeFor(today()) }}, hasn't been added for {{ $branch->name }} yet.</div>
    @endif

    <section class="panel">
        @if (! $branch)
            <div class="empty empty--lg">
                <i class="ri-building-2-line"></i>
                <strong>No active branch</strong>
                <span>Add a branch first, then its financial years.</span>
            </div>
        @elseif ($years->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-calendar-2-line"></i>
                <strong>No financial years for {{ $branch->name }}</strong>
                <span>Add {{ \App\Models\FinancialYear::codeFor(today()) }} to get started.</span>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">FY code</th>
                            <th scope="col">Dates</th>
                            <th scope="col">GST</th>
                            <th scope="col">Number codes</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($years as $year)
                            <tr>
                                <td><a href="{{ route('admin.financial-years.show', $year) }}" class="cell-title">{{ $year->code }}</a></td>
                                <td>{{ $year->starts_on->format('d M Y') }} – {{ $year->ends_on->format('d M Y') }}</td>
                                <td>
                                    @if ($year->files_gst)
                                        <span class="cell-title">{{ \App\Models\FinancialYear::SCHEMES[$year->gst_scheme] }}</span>
                                        <span class="cell-sub">{{ $year->filingLabel() }}</span>
                                    @else
                                        <span class="text-muted">No GST returns</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="party-branches">
                                        @foreach ($year->documents() as $type => $label) <span class="code-tag" title="{{ $label }}: {{ $year->sampleNumber($type) }}">{{ $year->{"{$type}_code"} }}</span> @endforeach
                                    </span>
                                </td>
                                <td>@include('admin.financial-years.status')</td>
                                <td class="actions">
                                    <a href="{{ route('admin.financial-years.show', $year) }}" class="icon-btn-sm" title="View" aria-label="View {{ $year->code }}"><i class="ri-eye-line"></i></a>
                                    @unless ($year->isClosed())
                                        @can('financial-years.update')
                                            <a href="{{ route('admin.financial-years.edit', $year) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $year->code }}"><i class="ri-pencil-line"></i></a>
                                        @endcan
                                        @can('financial-years.delete')
                                            <form method="POST" action="{{ route('admin.financial-years.destroy', $year) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $year->code }}"
                                                    data-confirm="Delete financial year {{ $year->code }}?" data-confirm-note="This can't be undone." data-confirm-yes="Delete year"><i class="ri-delete-bin-line"></i></button>
                                            </form>
                                        @endcan
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-foot">
                <span>Showing {{ $years->firstItem() }}–{{ $years->lastItem() }} of {{ $years->total() }}</span>
                {{ $years->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection

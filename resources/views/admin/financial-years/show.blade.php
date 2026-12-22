@extends('layouts.app')

@section('title', 'Financial year ' . $year->code)
@section('subtitle', $year->branch->name . ' · ' . $year->starts_on->format('d M Y') . ' to ' . $year->ends_on->format('d M Y'))

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.financial-years.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All years</a>
        @can('financial-years.close')
            @if ($year->isClosed())
                <form method="POST" action="{{ route('admin.financial-years.reopen', $year) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-outline" data-confirm="Reopen {{ $year->code }}?" data-confirm-note="Its details can be changed again." data-confirm-yes="Reopen year"><i class="ri-lock-unlock-line"></i> Reopen year</button>
                </form>
            @elseif ($year->status() === 'ended')
                <form method="POST" action="{{ route('admin.financial-years.close', $year) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-outline" data-confirm="Close {{ $year->code }}?" data-confirm-note="Nobody can change it until it is reopened." data-confirm-yes="Close year"><i class="ri-lock-line"></i> Close year</button>
                </form>
            @endif
        @endcan
        @if (! $year->isClosed())
            @can('financial-years.update')
                <a href="{{ route('admin.financial-years.edit', $year) }}" class="btn btn-primary"><i class="ri-pencil-line"></i> Edit</a>
            @endcan
        @endif
    </div>
@endsection

@section('content')
    <div class="row g-4">
        <div class="{{ $year->files_gst ? 'col-xl-4' : 'col-xl-6' }}">
            <section class="panel" aria-labelledby="details-heading">
                <div class="panel__head">
                    <h2 class="panel__title" id="details-heading">Details</h2>
                    @include('admin.financial-years.status')
                </div>
                <dl class="fy-facts">
                    @if (! $year->files_gst)
                        <div><dt>GST returns</dt><dd>Not filed</dd></div>
                    @else
                    <div><dt>GST scheme</dt><dd>{{ \App\Models\FinancialYear::SCHEMES[$year->gst_scheme] }}</dd></div>
                    <div><dt>GST filing</dt><dd>{{ $year->filingLabel() }}</dd></div>
                    <div><dt>Previous year's turnover</dt><dd>{{ $year->previous_turnover !== null ? \App\Support\Money::inr($year->previous_turnover) : 'Not entered' }}</dd></div>
                    @unless ($year->isComposition())
                        <div><dt>E-invoicing</dt><dd>{{ $year->e_invoicing ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>LUT number (ARN)</dt><dd>{{ $year->lut_arn ?: 'Not entered' }}</dd></div>
                    @endunless
                    @endif
                    @if ($year->isClosed())
                        <div><dt>Closed</dt><dd>{{ $year->closed_at->format('d M Y') }}{{ $year->closedBy ? ' by ' . $year->closedBy->name : '' }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="panel" aria-labelledby="numbers-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="numbers-heading">Document numbers</h2>
                        <p class="panel__desc">Each type starts from 001 every month.</p>
                    </div>
                </div>
                <dl class="fy-facts">
                    @foreach ($year->documents() as $type => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ $year->sampleNumber($type) }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </div>

        @if ($year->files_gst)
        <div class="col-xl-8">
            <section class="panel" aria-labelledby="gst-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="gst-heading">GST return dates</h2>
                        <p class="panel__desc">Standard due dates. Check the GST portal for extensions.</p>
                    </div>
                </div>
                <div class="table-responsive fy-returns">
                    <table class="data-table">
                        <thead>
                            <tr><th scope="col">Period</th><th scope="col">Return period</th><th scope="col">Return</th><th scope="col">Due date</th></tr>
                        </thead>
                        @foreach ($periods as $period)
                            <tbody class="fy-period">
                                @foreach ($period['returns'] as $return)
                                    <tr>
                                        @if ($loop->first)
                                            <th scope="rowgroup" rowspan="{{ count($period['returns']) }}">{{ $period['label'] }}</th>
                                            <td rowspan="{{ count($period['returns']) }}"><span class="code-tag">{{ $period['period'] }}</span></td>
                                        @endif
                                        <td>{{ $return['name'] }}</td>
                                        <td>{{ $return['due']->format('d M Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                        <tbody class="fy-period">
                            <tr><th scope="row" colspan="2">Whole year</th><td>{{ $annual['name'] }}</td><td>{{ $annual['due']->format('d M Y') }}</td></tr>
                        </tbody>
                    </table>
                </div>
                @if (! $year->isComposition() && $year->gst_filing === 'quarterly')
                    <div class="table-foot"><span>Quarterly GSTR-3B is due on the 22nd or the 24th, depending on your state. Tamil Nadu is the 22nd.</span></div>
                @endif
            </section>
        </div>
        @endif
    </div>
@endsection

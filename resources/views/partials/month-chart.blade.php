{{-- Columns by month. Takes $chart. Pointing at a month (or moving to it with Tab) shows its amounts; the table has them all. --}}
@php
    use App\Support\MonthChart;
    use App\Support\Money;
    $top = last($chart['ticks']);
@endphp

@if ($chart['empty'])
    <div class="empty"><i class="ri-bar-chart-2-line"></i>Nothing in these months yet.</div>
@else
    <div class="dash-chart {{ count($chart['months']) > 6 ? 'is-dense' : '' }}">
        <div class="dash-chart__grid" aria-hidden="true">
            @foreach ($chart['ticks'] as $tick) <span style="bottom:{{ round($tick / $top * 100, 3) }}%"><small>{{ MonthChart::short($tick) }}</small></span> @endforeach
        </div>
        <ul class="dash-chart__plot">
            @foreach ($chart['months'] as $month)
                <li tabindex="0" aria-label="{{ $month['date']->format('F Y') }}: {{ collect($month['values'])->map(fn ($v, $k) => $chart['series'][$k] . ' ' . Money::inr($v))->implode(', ') }}">
                    <div class="dash-chart__bars" aria-hidden="true">
                        @foreach ($month['values'] as $key => $value) <i class="dash-key--{{ $key }}" style="height:{{ round($value / $top * 100, 3) }}%"></i> @endforeach
                    </div>
                    <span class="dash-chart__month" aria-hidden="true">{{ $month['date']->format('M') }}</span>
                    <div class="dash-tip" aria-hidden="true">
                        <strong>{{ $month['date']->format('F Y') }}</strong>
                        @foreach ($month['values'] as $key => $value) <span><i class="dash-key dash-key--{{ $key }}"></i> {{ $chart['series'][$key] }} <b>{{ Money::inr($value) }}</b></span> @endforeach
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    <details class="dash-table">
        <summary>Show as a table</summary>
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead><tr><th scope="col">Month</th>@foreach ($chart['series'] as $name) <th scope="col" class="num">{{ $name }}</th> @endforeach</tr></thead>
                <tbody>
                    @foreach (array_reverse($chart['months']) as $month)
                        <tr><td>{{ $month['date']->format('M Y') }}</td>@foreach ($month['values'] as $value) <td class="num">{{ Money::inr($value) }}</td> @endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endif

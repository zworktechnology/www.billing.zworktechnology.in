@use('App\Support\Money')
<section class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">Returns of {{ $period['year']->code }}</h2>
            <p class="panel__desc">{{ $next ? 'Next: ' . $next['name'] . ' for ' . $next['label'] . ', due ' . $next['due']->format('d M Y') . '.' : 'Nothing else is due now.' }} Check the GST portal for extended dates.</p>
        </div>
        <a href="https://www.gst.gov.in" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm"><i class="ri-external-link-line"></i> GST portal</a>
    </div>
    <div class="table-responsive fy-returns">
        <table class="data-table">
            <thead><tr><th scope="col">Period</th><th scope="col">Return</th><th scope="col">Due date</th><th scope="col">Status</th><th scope="col">Filed</th><th scope="col" class="num">Tax paid</th><th scope="col" class="actions"><span class="visually-hidden">Actions</span></th></tr></thead>
            @foreach (array_reverse($returns) as $group)
                <tbody class="fy-period">
                    @foreach ($group['returns'] as $r)
                        <tr>
                            @if ($loop->first) <th scope="rowgroup" rowspan="{{ count($group['returns']) }}">{{ $group['label'] }}</th> @endif
                            <td>{{ $r['name'] }}</td>
                            <td class="text-nowrap">{{ $r['due']->format('d M Y') }}</td>
                            <td><span class="chip {{ $r['status'][1] }}">{{ $r['status'][0] }}</span></td>
                            <td class="text-nowrap">{{ $r['filing']?->filed_on->format('d M Y') ?? '—' }} @if ($r['filing']?->arn) <span class="cell-sub">ARN {{ $r['filing']->arn }}</span> @endif</td>
                            <td class="num money">{{ $r['filing']?->tax_paid !== null ? Money::inr($r['filing']->tax_paid) : '—' }}</td>
                            <td class="actions">
                                @can('gst.update')
                                    @php($what = $r['name'] . ' for ' . $group['label'])
                                    @if ($r['filing'])
                                        <a href="{{ route('gst.filing', ['branch' => $keep['branch'], 'period' => $group['period'], 'return' => $r['name']]) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $what }}"><i class="ri-pencil-line"></i></a>
                                        <form method="POST" action="{{ route('gst.filing.destroy', $r['filing']) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Not filed" aria-label="Mark {{ $what }} as not filed" data-confirm="Mark {{ $what }} as not filed?" data-confirm-note="The date, ARN and tax paid are removed here. Nothing changes on the GST portal." data-confirm-yes="Not filed"><i class="ri-close-line"></i></button>
                                        </form>
                                    @elseif ($r['open'])
                                        <a href="{{ route('gst.filing', ['branch' => $keep['branch'], 'period' => $group['period'], 'return' => $r['name']]) }}" class="btn btn-outline btn-sm text-nowrap" aria-label="Mark {{ $what }} as filed">Mark as filed</a>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
</section>

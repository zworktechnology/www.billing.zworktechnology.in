{{--
    A printed A4 report with one table. Takes:
    $heading, $under, $seller, $what (list, statement ...)
    $facts    label => value; the last one stands out
    $account  who or what it is about: [title, name, list of lines], or null
    $columns  label => whether it is a number
    $rows     lists of cells; a cell is a text, or [text, small text below it]
    $foot     the cells of the total row, or null
    $sums     label => value, below the table; the last one stands out
    $explain  [title, text] beside them
    $size     paper__ledger (starts with a date), paper__names (starts with a name), or both (a date and many columns)
--}}
<article class="paper" aria-label="{{ $heading }}">
    @include('billing.paper-head')

    <dl class="paper__facts">
        @foreach ($facts as $label => $value) <div @class(['paper__due' => $loop->last])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach
    </dl>

    <div class="paper__parties">
        <div>
            <h3>From</h3>
            <p class="paper__name">{{ $seller['name'] }}</p>
            <p>{{ $seller['address'] }}</p>
        </div>
        @if ($account ?? null)
            <div>
                <h3>{{ $account[0] }}</h3>
                <p class="paper__name">{{ $account[1] }}</p>
                @foreach (array_filter($account[2]) as $line) <p>{{ $line }}</p> @endforeach
            </div>
        @endif
    </div>

    <table class="paper__items {{ $size }}">
        <thead><tr>@foreach ($columns as $label => $number) <th @class(['is-num' => $number])>{{ $label }}</th> @endforeach</tr></thead>
        <tbody>
            @php($numbers = array_values($columns))
            @forelse ($rows as $cells)
                <tr>
                    @foreach ($cells as $i => $cell)
                        <td @class(['is-num' => $numbers[$i], 'is-text' => ! $numbers[$i]])>{{ is_array($cell) ? $cell[0] : $cell }}@if (is_array($cell) && ($cell[1] ?? '') !== '')<small>{{ $cell[1] }}</small>@endif</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}">{{ $empty }}</td></tr>
            @endforelse
            @if ($rows && ($foot ?? null)) <tr class="paper__total">@foreach ($foot as $i => $cell) <td @class(['is-num' => $numbers[$i]])>{{ $cell }}</td> @endforeach</tr> @endif
        </tbody>
    </table>

    <div class="paper__sum">
        <div>
            <h3>{{ $explain[0] }}</h3>
            <p>{{ $explain[1] }}</p>
        </div>
        <dl>@foreach ($sums as $label => $value) <div @class(['paper__net' => $loop->last])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach</dl>
    </div>

    <div class="paper__end"></div>

    @include('billing.paper-foot')
</article>

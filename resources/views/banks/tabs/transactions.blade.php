@php
    $filtered = (bool) array_filter($filters);
    $link = fn (?string $direction) => route('banks.show', [$account] + array_filter(['direction' => $direction] + $filters));
    $statement = fn (array $do) => route('banks.statement', [$account] + $do + array_filter(['from' => $filters['from'], 'to' => $filters['to']]));
    $showBranch = $account->branches->count() > 1;
    $canChange = auth()->user()->can('bank-entries.update');
    $canDelete = auth()->user()->can('bank-entries.delete');
    $opening = (float) $account->opening_balance;
@endphp

<section class="panel">
    <form method="GET" action="{{ route('banks.show', $account) }}" class="toolbar" role="search">
        <div class="toolbar__search">
            <i class="ri-search-line" aria-hidden="true"></i>
            <label for="q" class="visually-hidden">Search transactions</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Search name, reference or amount">
            @if ($filters['direction']) <input type="hidden" name="direction" value="{{ $filters['direction'] }}"> @endif
        </div>
        <div class="toolbar__filters">
            <label for="from" class="visually-hidden">From date</label>
            <input type="date" id="from" name="from" value="{{ $filters['from'] }}" class="form-control" title="From date">
            <span class="text-muted">to</span>
            <label for="to" class="visually-hidden">To date</label>
            <input type="date" id="to" name="to" value="{{ $filters['to'] }}" class="form-control" title="To date">
            <button type="submit" class="btn btn-outline btn-sm">Show</button>
            @if ($filtered) <a href="{{ route('banks.show', $account) }}" class="btn btn-sm">Clear</a> @endif
            <nav class="seg" aria-label="Filter by direction">
                @foreach (['' => 'All', 'in' => 'Money in', 'out' => 'Money out'] as $key => $label)
                    <a href="{{ $link($key) }}" class="{{ (string) $filters['direction'] === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </form>

    <div class="filters__sums statement-bar">
        <span>{{ $filters['from'] || $filters['to'] ? 'Bank statement for these dates' : 'Bank statement for this financial year' }}</span>
        <div class="filters__end">
            <a href="{{ $statement(['print' => 1]) }}" class="btn btn-outline btn-sm"><i class="ri-printer-line"></i> Print</a>
            <a href="{{ $statement(['download' => 'pdf']) }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> Download</a>
        </div>
    </div>

    @if ($entries->isEmpty() && $filtered)
        <div class="empty empty--lg"><i class="ri-arrow-left-right-line" aria-hidden="true"></i><strong>No transactions match</strong><span>Try other dates or another search.</span></div>
    @else
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Transaction</th>
                        <th scope="col">Paid by</th>
                        @if ($showBranch) <th scope="col">Branch</th> @endif
                        <th scope="col" class="num">Money in</th>
                        <th scope="col" class="num">Money out</th>
                        <th scope="col" class="num">Balance</th>
                        @if ($canChange || $canDelete) <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th> @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        @php
                            $running = round($opening + (float) $entry->running, 2);
                            [$title, $sub] = [$entry->title(), $entry->note()];
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $entry->entry_date->format('d M Y') }}</td>
                            <td>
                                <span class="cell-title">{{ $title }}</span>
                                @if ($sub) <span class="cell-sub text-break">{{ $sub }}</span> @endif
                            </td>
                            <td>
                                <span>{{ $entry->method ? \App\Models\BankEntry::METHODS[$entry->method] : '—' }}</span>
                                @if ($entry->reference) <span class="cell-sub text-break">{{ $entry->reference }}</span> @endif
                            </td>
                            @if ($showBranch) <td><span class="code-tag" title="{{ $entry->branch->name }}">{{ $entry->branch->code }}</span></td> @endif
                            <td class="num money is-plus">{{ $entry->direction === 'in' ? \App\Support\Money::inr($entry->amount) : '' }}</td>
                            <td class="num money">{{ $entry->direction === 'out' ? \App\Support\Money::inr($entry->amount) : '' }}</td>
                            <td class="num"><strong class="money {{ $running < 0 ? 'is-minus' : '' }}">{{ \App\Support\Money::inr($running) }}</strong></td>
                            @if ($canChange || $canDelete)
                                <td class="actions">
                                    @if ($entry->receipt)
                                        @can('payment-receipts.view') <a href="{{ route('payment-receipts.show', $entry->receipt) }}" class="icon-btn-sm" title="Open payment receipt" aria-label="Open {{ $entry->receipt->number }}"><i class="ri-hand-coin-line"></i></a> @endcan
                                    @endif
                                    @if ($entry->expense)
                                        @can('expenses.view') <a href="{{ route('expenses.show', $entry->expense) }}" class="icon-btn-sm" title="Open expense" aria-label="Open expense {{ $title }}"><i class="ri-shopping-bag-3-line"></i></a> @endcan
                                    @endif
                                    @if ($canChange && ! $entry->receipt && ! $entry->expense)
                                        <a href="{{ route('bank-entries.edit', $entry) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $title }}"><i class="ri-pencil-line"></i></a>
                                    @endif
                                    @if ($canDelete && ! $entry->receipt && ! $entry->expense)
                                        <form method="POST" action="{{ route('bank-entries.destroy', $entry) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $title }}"
                                                data-confirm="Delete this {{ $entry->isTransfer() ? 'transfer' : 'entry' }}?" data-confirm-note="{{ $entry->isTransfer() ? 'It will be removed from both accounts, and their balances will change.' : 'The balance will change.' }}" data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    @if (! $filtered && $entries->onLastPage())
                        <tr>
                            <td class="text-nowrap">{{ $account->opening_date->format('d M Y') }}</td>
                            <td colspan="{{ $showBranch ? 5 : 4 }}"><span class="cell-title">Opening balance</span></td>
                            <td class="num"><strong class="money {{ $opening < 0 ? 'is-minus' : '' }}">{{ \App\Support\Money::inr($opening) }}</strong></td>
                            @if ($canChange || $canDelete) <td></td> @endif
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
        @if ($entries->total())
            <div class="table-foot">
                <span>Showing {{ $entries->firstItem() }}–{{ $entries->lastItem() }} of {{ $entries->total() }}</span>
                {{ $entries->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    @endif
</section>

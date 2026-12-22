@php
    $titles = ['bank.created' => 'Account added', 'bank.updated' => 'Account details changed', 'bank_entry.created' => 'recorded', 'bank_entry.updated' => 'changed', 'bank_entry.deleted' => 'deleted'];
    $names = ['ifsc' => 'IFSC code', 'upi_id' => 'UPI ID', 'is_active' => 'status', 'entry_date' => 'date', 'branch_id' => 'branch', 'bank_account_id' => 'account', 'method' => 'paid by', 'category' => 'what for'];
@endphp

<section class="panel">
    @if ($activity->isEmpty())
        <div class="empty empty--lg"><i class="ri-history-line" aria-hidden="true"></i><strong>No activity yet</strong><span>Changes to this account will be listed here.</span></div>
    @else
        <div class="panel__body">
            <ul class="rows">
                @foreach ($activity as $entry)
                    @php
                        $about = $entry->context;
                        $what = Str::after($entry->event, '.');
                        $fields = array_map(fn ($f) => $names[$f] ?? str_replace('_', ' ', $f), $about['fields'] ?? []);
                        $title = isset($about['amount'])
                            ? \App\Support\Money::inr($about['amount']) . ($about['direction'] === 'in' ? ' in ' : ' out ') . $titles[$entry->event]
                            : $titles[$entry->event];
                        $meta = array_filter([$entry->user?->name ?? 'Someone', isset($about['date']) ? 'for ' . \Illuminate\Support\Carbon::parse($about['date'])->format('d M Y') : null, $fields ? implode(', ', $fields) : null]);
                    @endphp
                    <li>
                        <span class="tone tone--{{ ['created' => 'ok', 'updated' => 'info', 'deleted' => 'danger'][$what] }}" aria-hidden="true"><i class="{{ ['created' => 'ri-add-line', 'updated' => 'ri-pencil-line', 'deleted' => 'ri-delete-bin-line'][$what] }}"></i></span>
                        <div class="rows__main">
                            <div class="rows__title">{{ $title }}</div>
                            <div class="rows__meta">{{ implode(' · ', $meta) }}</div>
                        </div>
                        <time class="rows__side" datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('d M Y, h:i A') }}</time>
                    </li>
                @endforeach
            </ul>
        </div>
        @if ($activity->hasPages())
            <div class="panel__foot">
                <span>Showing {{ $activity->firstItem() }}–{{ $activity->lastItem() }} of {{ $activity->total() }}</span>
                {{ $activity->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    @endif
</section>

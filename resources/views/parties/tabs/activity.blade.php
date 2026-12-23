@php
    $names = ['name' => 'contact person', 'company_name' => 'business name', 'gst_treatment' => 'GST type', 'gstin' => 'GSTIN', 'pan' => 'PAN',
        'whatsapp' => 'WhatsApp', 'udyam_number' => 'Udyam number', 'pincode' => 'PIN code', 'payment_days' => 'payment terms', 'tds_percent' => 'TDS rate',
        'bank_holder' => 'account holder', 'bank_account' => 'account number', 'bank_code' => 'IFSC code', 'upi_id' => 'UPI ID', 'is_active' => 'status', 'kind' => 'type',
        'old_balance_date' => 'old balance date', 'old_balance_branch_id' => 'old balance branch'];
@endphp

<section class="panel">
    @if ($activity->isEmpty())
        <div class="empty empty--lg"><i class="ri-history-line" aria-hidden="true"></i><strong>No activity yet</strong><span>Changes to this {{ $type }} will be listed here.</span></div>
    @else
        <div class="panel__body">
            <ul class="rows">
                @foreach ($activity as $entry)
                    @php
                        $added = str_ends_with($entry->event, '.created');
                        $fields = array_map(fn ($f) => $names[$f] ?? str_replace('_', ' ', $f), $entry->context['fields'] ?? []);
                    @endphp
                    <li>
                        <span class="tone tone--{{ $added ? 'ok' : 'info' }}" aria-hidden="true"><i class="{{ $added ? 'ri-add-line' : 'ri-pencil-line' }}"></i></span>
                        <div class="rows__main">
                            <div class="rows__title">{{ $added ? ucfirst($type) . ' added' : 'Details changed' }}</div>
                            <div class="rows__meta">{{ $entry->user?->name ?? 'Someone' }}{{ $fields ? ' · ' . implode(', ', $fields) : '' }}</div>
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

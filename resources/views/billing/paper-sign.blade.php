{{-- Takes $seller and $signature (none if the branch has no signature). --}}
@if ($signature)
    <div class="paper__sign">
        <img src="{{ $signature }}" alt="Signature for {{ $seller['name'] }}">
        <strong>For {{ $seller['name'] }}</strong>
        <span>Authorised signatory</span>
    </div>
@endif

{{-- One line of the form. Takes $i (its place, or __i__ in the template) and $item. --}}
@php
    $bad = fn (string $f) => $errors->has("items.{$i}.{$f}") ? 'is-invalid' : '';
    $plain = fn ($v) => is_numeric($v) ? (string) (float) $v : $v;
    $problems = collect(['description', 'hsn', 'quantity', 'unit', 'rate', 'tax_rate'])->map(fn ($f) => $errors->first("items.{$i}.{$f}"))->filter()->unique();
@endphp
<div class="lines__row" data-line>
    <label class="lines__wide"><span>Particulars</span>
        <input type="text" name="items[{{ $i }}][description]" maxlength="255" autocomplete="off" class="form-control {{ $bad('description') }}" value="{{ $item['description'] ?? '' }}" placeholder="e.g. Meta Ads"></label>
    <label data-tax-only><span>HSN / SAC</span>
        <input type="text" name="items[{{ $i }}][hsn]" maxlength="8" inputmode="numeric" autocomplete="off" class="form-control {{ $bad('hsn') }}" value="{{ $item['hsn'] ?? '' }}" data-hsn></label>
    <label><span>Quantity</span>
        <input type="text" name="items[{{ $i }}][quantity]" maxlength="12" inputmode="decimal" autocomplete="off" class="form-control lines__num {{ $bad('quantity') }}" value="{{ $plain($item['quantity'] ?? 1) }}" data-qty></label>
    <label><span>Unit</span>
        <select name="items[{{ $i }}][unit]" class="form-select {{ $bad('unit') }}">
            @foreach (config('invoice.units') as $key => $label) <option value="{{ $key }}" @selected(($item['unit'] ?? 'Nos') === $key)>{{ $label }}</option> @endforeach
        </select></label>
    <label><span>Unit cost (₹)</span>
        <input type="text" name="items[{{ $i }}][rate]" maxlength="16" inputmode="decimal" autocomplete="off" class="form-control lines__num {{ $bad('rate') }}" value="{{ $plain($item['rate'] ?? '') }}" data-rate></label>
    <label data-tax-only><span>GST</span>
        <select name="items[{{ $i }}][tax_rate]" class="form-select {{ $bad('tax_rate') }}" data-tax-rate>
            @foreach (config('invoice.tax_rates') as $rate) <option value="{{ $rate }}" @selected((float) ($item['tax_rate'] ?? config('invoice.tax_rate')) === (float) $rate)>{{ $rate }}%</option> @endforeach
        </select></label>
    <div class="lines__amount"><span>Amount</span><output class="money" data-amount>₹0.00</output></div>
    <button type="button" class="icon-btn-sm icon-btn-sm--danger lines__remove" data-remove-line title="Remove" aria-label="Remove this item"><i class="ri-close-line"></i></button>
    @if ($problems->isNotEmpty()) <p class="lines__error">{{ $problems->implode(' ') }}</p> @endif
</div>

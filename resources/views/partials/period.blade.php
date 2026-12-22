{{-- Chooses the dates of a report. Takes $period. The form around it needs data-filters. --}}
<select name="period" class="form-select" data-auto-submit="dates" aria-label="Dates">
    @foreach ($period->choices() as $key => $label) <option value="{{ $key }}" @selected($period->key === (string) $key)>{{ $label }}</option> @endforeach
</select>
<div class="filters__dates" data-dates @if ($period->key !== 'dates') hidden @endif>
    <input type="date" name="from" value="{{ $period->from?->format('Y-m-d') }}" class="form-control" aria-label="From date">
    <span>to</span>
    <input type="date" name="to" value="{{ $period->to->format('Y-m-d') }}" class="form-control" aria-label="To date">
    <button type="submit" class="btn btn-primary btn-sm">Show</button>
</div>

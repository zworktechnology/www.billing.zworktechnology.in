@php [$label, $class] = $document::STATUSES[$document->status()]; @endphp
<span class="chip {{ $class }}">{{ $label }}</span>

@if ($tag)
    <span class="tf-tag {{ $tag === 'main' ? 'tf-tag--main' : '' }}">· {{ $tag === 'main' ? 'Main method' : 'Backup' }}</span>
@endif

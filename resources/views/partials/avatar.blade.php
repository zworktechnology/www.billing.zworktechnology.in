{{-- Profile picture, or initials when there isn't one. Takes $user and $class. --}}
@if ($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="" class="{{ $class }} is-photo">
@else
    <span class="{{ $class }}" aria-hidden="true">{{ $user->initials() }}</span>
@endif

{{-- Every error page. Signed-in people keep the menu, except when the server itself has a problem. --}}
@php
    $code = $exception->getStatusCode();
    $me = $code < 500 ? auth()->user() : null;

    [$icon, $title, $text] = match (true) {
        $code === 401 => ['ri-lock-2-line', 'Please sign in', 'You need to sign in to open this page.'],
        $code === 403 => ['ri-lock-2-line', "You don't have access to this page", 'Your role does not include what this page needs.'],
        $code === 404 => ['ri-compass-3-line', "We can't find this page", 'It may have been deleted, or the link is wrong.'],
        $code === 419 => ['ri-timer-line', 'This page was open too long', 'Nothing was saved. Go back, reload the page and try again.'],
        $code === 429 => ['ri-timer-line', 'Too many tries', 'Please wait a minute and try again.'],
        $code === 503 => ['ri-tools-line', 'We are updating the software', 'It will be back in a few minutes.'],
        $code >= 500 => ['ri-error-warning-line', 'Something went wrong', 'The problem is on our side. Try again in a moment.'],
        default => ['ri-error-warning-line', "This page can't be opened", 'Go back and try again.'],
    };

    // What was missing, when the page asked for a permission
    $needs = $exception instanceof \Spatie\Permission\Exceptions\UnauthorizedException
        ? array_map(\App\Support\Access::describe(...), $exception->getRequiredPermissions()) : [];

    // A reason written by the software itself
    if ($code === 403 && ! $needs && $exception->getMessage() && ! $exception->getPrevious()) {
        $text = $exception->getMessage();
    }

    $canFix = $code === 403 && $needs && $me?->hasTopRole() && $me->can('roles.update');
    $back = url()->previous();
    $back = str_starts_with($back, url('/') . '/') && $back !== request()->fullUrl() ? $back : null;
@endphp

@extends($me ? 'layouts.app' : 'errors.layout')

@section('title', $title)

@section('header')
    <section class="oops" aria-labelledby="oops-title">
        <div class="oops__art" aria-hidden="true">
            <span>{{ $code }}</span>
            <i class="{{ $icon }}"></i>
        </div>

        <h1 id="oops-title" class="oops__title">{{ $title }}</h1>
        <p class="oops__text">{{ $text }}</p>

        @if ($needs)
            <dl class="oops__facts">
                <div><dt>Permission needed</dt><dd>{{ implode(' or ', $needs) }}</dd></div>
                @if ($me) <div><dt>Your role</dt><dd>{{ $me->getRoleNames()->implode(', ') ?: 'No role yet' }}</dd></div> @endif
            </dl>
            @unless ($canFix) <p class="oops__hint">If you need this page, ask your administrator to add it to your role.</p> @endunless
        @endif

        <div class="oops__actions">
            @if ($code >= 500)
                <a href="{{ request()->isMethod('GET') ? request()->fullUrl() : url('/') }}" class="btn btn-primary"><i class="ri-refresh-line"></i> Try again</a>
            @else
                @if ($back) <a href="{{ $back }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Go back</a> @endif
                @if ($canFix) <a href="{{ route('admin.roles.matrix') }}" class="btn btn-outline"><i class="ri-shield-user-line"></i> Edit permissions</a> @endif
                <a href="{{ url($me ? '/home' : '/') }}" class="btn btn-primary">{{ $me ? 'Go to dashboard' : 'Go to the start page' }}</a>
            @endif
        </div>
    </section>
@endsection

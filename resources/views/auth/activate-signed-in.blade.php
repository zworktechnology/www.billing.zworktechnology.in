@extends('layouts.secure')

@section('title', 'Sign out first')

@section('intro')
    <div class="secure-badge secure-badge--warn" aria-hidden="true"><i class="ri-user-shared-line"></i></div>

    <h1 class="secure-title">You're signed in as {{ $current->username }}</h1>
    <p class="secure-subtitle">
        This activation link is for a new account. Sign out, then open the link again.
    </p>
@endsection

@section('content')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="secure-btn">
            <span>Sign out</span><i class="ri-logout-box-r-line" aria-hidden="true"></i>
        </button>
    </form>
@endsection

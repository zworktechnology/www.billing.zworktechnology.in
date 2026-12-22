@extends('layouts.app')

@section('title', 'Edit permissions')
@section('subtitle', 'Click a letter to give or take away a permission.')

@section('actions')
    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Roles &amp; permissions</a>
@endsection

@section('content')
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    <form method="POST" action="{{ route('admin.roles.matrix.update') }}" data-submit-once>
        @csrf
        @method('PUT')
        @foreach ($roles as $role)
            @unless (\App\Support\Access::isTop($role) && ! auth()->user()->hasTopRole()) <input type="hidden" name="roles[]" value="{{ $role->uid }}"> @endunless
        @endforeach

        <section class="panel">
            <div class="pt-3">@include('admin.roles.matrix-table', ['editing' => true])</div>
            <div class="panel__foot">
                <span>Changes apply to everyone with the role straight away. {{ implode(' and ', \App\Support\Access::topRoles()) }} always keep Access and Roles, so nobody is locked out.</span>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="ri-save-3-line"></i> Save changes</button>
                </div>
            </div>
        </section>
        <input type="hidden" name="complete" value="1">
    </form>
@endsection

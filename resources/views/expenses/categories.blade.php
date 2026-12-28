@extends('layouts.app')

@use('App\Models\Expense')

@section('title', 'Expense categories')
@section('subtitle', 'Petty cash, personal and other expenses each have their own list, used in every branch.')

@section('actions')
    @can('expenses.view') <a href="{{ route('expenses.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Expenses</a> @endcan
@endsection

@section('content')
    <div class="row g-4">
        @foreach (Expense::CATEGORISED as $type)
            @php
                $list = $categories->get($type, collect());
                $bag = $errors->getBag($type);
            @endphp
            <div class="col-xl-6">
                <section class="panel" aria-labelledby="cat-{{ $type }}">
                    <div class="panel__head panel__head--ruled">
                        <div>
                            <h2 class="panel__title" id="cat-{{ $type }}"><i class="{{ Expense::TYPES[$type]['icon'] }}" aria-hidden="true"></i> {{ Expense::TYPES[$type]['label'] }}</h2>
                            <p class="cat-about">{{ Expense::TYPES[$type]['about'] }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('expense-categories.store') }}" class="cat-add" data-submit-once novalidate>
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <input type="text" name="name" maxlength="60" class="form-control {{ $bag->has('name') ? 'is-invalid' : '' }}" value="{{ $bag->has('name') ? old('name') : '' }}" placeholder="New category" aria-label="New category for {{ Expense::TYPES[$type]['label'] }}">
                        <button type="submit" class="btn btn-primary"><i class="ri-add-line"></i> Add</button>
                        @if ($bag->has('name')) <div class="invalid-feedback d-block">{{ $bag->first('name') }}</div> @endif
                    </form>
                    <ul class="cat-list">
                        @foreach ($list as $category)
                            @php $wrong = $errors->getBag($category->uid)->first('name'); @endphp
                            <li>
                                <form method="POST" action="{{ route('expense-categories.update', $category) }}" class="cat-list__name" novalidate>
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $wrong ? old('name') : $category->name }}" maxlength="60" class="form-control {{ $wrong ? 'is-invalid' : '' }}" aria-label="Name of {{ $category->name }}">
                                    <button type="submit" class="btn btn-outline">Save</button>
                                    @if ($wrong) <div class="invalid-feedback d-block">{{ $wrong }}</div> @endif
                                </form>
                                <small>{{ $category->expenses_count }} {{ Str::plural('expense', $category->expenses_count) }}</small>
                                @if ($category->expenses_count)
                                    <span class="icon-btn-sm is-disabled" title="In use" aria-label="In use"><i class="ri-lock-line"></i></span>
                                @else
                                    <form method="POST" action="{{ route('expense-categories.destroy', $category) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $category->name }}" data-confirm="Delete {{ $category->name }}?" data-confirm-note="No expense uses it." data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        @endforeach
    </div>
@endsection

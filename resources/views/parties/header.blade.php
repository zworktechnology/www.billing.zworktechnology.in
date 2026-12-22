{{-- Name, figures and tabs. Takes $party, $type, $module, $tabs, $tab and, to show them, $figures. --}}
<section class="panel party-hero" aria-label="{{ ucfirst($type) }}">
    <div class="party-hero__top">
        <div class="party-id">
            <span class="party-id__badge" aria-hidden="true">{{ $party->initials() }}</span>
            <div>
                <h1 class="page-title">{{ $party->displayName() }}</h1>
                <div class="party-id__meta">
                    <span>{{ $party->code() }}</span>
                    <span>{{ ucfirst($party->kind) }}</span>
                    @if ($party->location() !== '—') <span>{{ $party->location() }}</span> @endif
                    <span class="chip {{ $party->is_active ? 'chip--ok' : 'chip--muted' }}">{{ $party->is_active ? 'Active' : 'Inactive' }}</span>
                </div>
            </div>
        </div>
        <div class="party-hero__actions">
            <a href="{{ route($module . '.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All {{ $module }}</a>
            @can($module . '.update')
                <a href="{{ route($module . '.edit', $party) }}" class="btn btn-primary"><i class="ri-pencil-line"></i> Edit{{ isset($figures) ? '' : ' ' . $type }}</a>
            @endcan
        </div>
    </div>
    @isset ($figures)
    <dl class="statement">
        @foreach ($figures as $label => [$value, $hint])
            <div>
                <dt>{{ $label }}</dt>
                <dd class="statement__value money">{{ $value }}</dd>
                <dd class="statement__hint">{{ $hint }}</dd>
            </div>
        @endforeach
    </dl>
    @endisset
</section>

<nav class="settings-tabs" aria-label="{{ ucfirst($type) }} pages">
    @foreach ($tabs as $key => [$label, $icon])
        <a href="{{ $key === 'overview' ? route($module . '.show', $party) : route($module . '.tab', [$party, $key]) }}"
            class="{{ $tab === $key ? 'is-active' : '' }}" @if ($tab === $key) aria-current="page" @endif><i class="{{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>

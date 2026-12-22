@extends('layouts.app')

@section('title', 'Application log')
@section('subtitle', 'Errors, warnings and notes the application writes to storage/logs. Newest first.')

@php
    $levelTone = ['emergency' => 'danger', 'alert' => 'danger', 'critical' => 'danger', 'error' => 'danger', 'warning' => 'warn', 'notice' => 'info', 'info' => 'info', 'debug' => 'muted'];
    $query = fn (array $extra) => array_filter(array_merge(['file' => $file['name'] ?? null, 'q' => $filters['q'] ?? null], $extra));
@endphp

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('admin.logs.application') }}" class="toolbar toolbar--wrap" role="search">
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <label for="q" class="visually-hidden">Search the log</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search messages">
            </div>
            <div class="toolbar__filters">
                <label class="visually-hidden" for="file">Log file</label>
                <select id="file" name="file" class="form-select form-select-sm" data-auto-submit>
                    @forelse ($files as $f)
                        <option value="{{ $f['name'] }}" @selected(($file['name'] ?? '') === $f['name'])>
                            {{ $f['name'] }} · {{ \Illuminate\Support\Number::fileSize($f['size'], 1) }}
                        </option>
                    @empty
                        <option value="">No log files</option>
                    @endforelse
                </select>
                @if (! empty($filters['level']))<input type="hidden" name="level" value="{{ $filters['level'] }}">@endif
                <button type="submit" class="btn btn-primary btn-sm"><i class="ri-search-line"></i> Search</button>
            </div>
        </form>

        @if ($file)
            <nav class="level-tabs" aria-label="Filter by level">
                <a href="{{ route('admin.logs.application', $query([])) }}" class="{{ empty($filters['level']) ? 'is-active' : '' }}">All <span>{{ $total }}</span></a>
                @foreach ($levels as $level)
                    @if ($counts->get($level))
                        <a href="{{ route('admin.logs.application', $query(['level' => $level])) }}" class="level-tabs__{{ $levelTone[$level] }} {{ ($filters['level'] ?? '') === $level ? 'is-active' : '' }}">
                            {{ ucfirst($level) }} <span>{{ $counts->get($level) }}</span>
                        </a>
                    @endif
                @endforeach
                <span class="level-tabs__meta">
                    Updated {{ \Illuminate\Support\Carbon::createFromTimestamp($file['modified'])->diffForHumans() }}
                    @if ($truncated) · showing the newest 4 MB @endif
                </span>
            </nav>
        @endif

        @if ($entries->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-file-list-3-line"></i>
                <strong>{{ $file ? 'Nothing to show' : 'No log files yet' }}</strong>
                <span>{{ $file ? 'No entries match this filter.' : 'Entries appear here when the application writes to its log.' }}</span>
            </div>
        @else
            <ul class="log-list">
                @foreach ($entries as $i => $e)
                    @php $tone = $levelTone[$e['level']] ?? 'muted'; @endphp
                    <li class="log-entry log-entry--{{ $tone }}">
                        <div class="log-entry__head">
                            <span class="chip chip--{{ $tone === 'warn' ? 'warn' : ($tone === 'info' ? 'primary' : $tone) }}">{{ strtoupper($e['level']) }}</span>
                            <time class="log-entry__time">{{ \Illuminate\Support\Str::of($e['time'])->replace('T', ' ')->before('.')->limit(19, '') }}</time>
                            <span class="log-entry__env">{{ $e['env'] }}</span>
                        </div>
                        <p class="log-entry__msg">{{ $e['message'] }}</p>
                        @if ($e['details'] !== '')
                            <details class="log-entry__more">
                                <summary>Show details</summary>
                                <pre>{{ $e['details'] }}</pre>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="table-foot">
                <span>Showing {{ $entries->firstItem() }}–{{ $entries->lastItem() }} of {{ $entries->total() }}</span>
                {{ $entries->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection

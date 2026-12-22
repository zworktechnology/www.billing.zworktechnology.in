{{-- Permission matrix. Takes $roles, $sections, $editing and, when editing, $grantable. --}}
@php
    $used = $sections->flatten(1)->flatMap(fn ($row) => $row['permissions'])->pluck('letter')->unique();
    $legend = collect(config('access.letters'))->filter(fn ($l, $letter) => $used->contains($letter));
    $held = $roles->mapWithKeys(fn ($r) => [$r->id => $r->permissions->pluck('name')->flip()]);
    // After a failed save show what was ticked, not what is stored.
    $retry = $editing && old('complete');
@endphp

<ul class="matrix-legend">
    @foreach ($legend as $letter => $info)
        <li><span class="perm perm--{{ strtolower($letter) }}" aria-hidden="true">{{ $letter }}</span> {{ $info['label'] }}</li>
    @endforeach
    <li><span class="perm-none" aria-hidden="true">—</span> No access</li>
</ul>

<div class="table-responsive">
    <table class="matrix {{ $editing ? 'is-editing' : '' }}">
        <thead>
            <tr>
                <th scope="col">Module</th>
                @foreach ($roles as $role)
                    <th scope="col">{{ $role->name }}<small>{{ $role->users_count }} {{ $role->users_count === 1 ? 'person' : 'people' }}</small>
                        @if ($editing && ! (\App\Support\Access::isTop($role) && ! auth()->user()->hasTopRole()))
                            <button type="button" class="link-btn" data-check-all="{{ $role->uid }}" aria-label="Select or clear all for {{ $role->name }}">Select / clear all</button>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($sections as $section => $rows)
                <tr class="matrix__section"><th scope="colgroup" colspan="{{ $roles->count() + 1 }}"><span>{{ $section }}</span></th></tr>
                @foreach ($rows as $row)
                    @php $rowId = 'matrix-' . $loop->parent->index . '-' . $loop->index; @endphp
                    <tr>
                        <th scope="row">
                            <button type="button" class="matrix__toggle" data-matrix-toggle aria-expanded="false" aria-controls="{{ $rowId }}">
                                <i class="ri-arrow-right-s-fill" aria-hidden="true"></i>{{ $row['label'] }}
                            </button>
                        </th>
                        @foreach ($roles as $role)
                            @php
                                $closed = \App\Support\Access::isTop($role) && ! auth()->user()->hasTopRole();
                                $has = fn ($p) => $held[$role->id]->has($p['name']);
                            @endphp
                            <td data-matrix-cell>
                                <div class="perm-set">
                                    @if ($editing)
                                        @foreach ($row['permissions'] as $p)
                                            @php
                                                $fixed = \App\Support\Access::isFixed($role, $p['name']);
                                                $locked = $closed || $fixed || ! $grantable->contains($p['name']);
                                            @endphp
                                            <label class="perm-toggle" title="{{ $p['help'] }}{{ $fixed ? ' (always on for this role)' : '' }}">
                                                <input type="checkbox" class="visually-hidden" name="matrix[{{ $role->uid }}][]" value="{{ $p['name'] }}" data-letter="{{ $p['letter'] }}" data-check-group="{{ $role->uid }}"
                                                    aria-label="{{ $role->name }}, {{ $row['label'] }}: {{ $p['help'] }}"
                                                    @checked($retry && ! $locked ? in_array($p['name'], (array) old("matrix.{$role->uid}", []), true) : $has($p)) @disabled($locked)>
                                                <span class="perm perm--{{ $p['tone'] }}" aria-hidden="true">{{ $p['letter'] }}</span>
                                            </label>
                                        @endforeach
                                    @else
                                        @forelse (array_filter($row['permissions'], $has) as $p)
                                            <span class="perm perm--{{ $p['tone'] }}" title="{{ $p['help'] }}"><span aria-hidden="true">{{ $p['letter'] }}</span><span class="visually-hidden">{{ $p['help'] }}. </span></span>
                                        @empty
                                            <span class="perm-none" title="No access"><span aria-hidden="true">—</span><span class="visually-hidden">No access</span></span>
                                        @endforelse
                                    @endif
                                </div>
                            </td>
                        @endforeach
                    </tr>
                    <tr class="matrix__help" id="{{ $rowId }}">
                        <td colspan="{{ $roles->count() + 1 }}">
                            <ul>
                                @foreach ($row['permissions'] as $p)
                                    <li><span class="perm perm--{{ $p['tone'] }}" aria-hidden="true">{{ $p['letter'] }}</span> {{ $p['help'] }}</li>
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</div>

@extends('layouts.app')

@section('title', __('Roles & Permissions'))

@push('styles')
<style>
    .rp-card { background: #fff; border: 1px solid #e8ebed; border-radius: 8px; }
    .rp-table { width: 100%; border-collapse: collapse; }
    .rp-table th, .rp-table td { padding: 10px 14px; border-bottom: 1px solid #f0f1f3; vertical-align: middle; }
    .rp-table thead th { background: #fafbfe; font-size: 13px; text-align: center; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
    .rp-table thead th:first-child { text-align: left; }
    .rp-table td.rp-cell { text-align: center; width: 110px; }
    .rp-group td { background: #f7f8fb; font-weight: 600; color: #1b2230; font-size: 13px; }
    .rp-group .rp-cell label { font-weight: 400; font-size: 12px; color: #6b7280; cursor: pointer; margin: 0; }
    .rp-locked { color: #0d7a55; font-size: 18px; }
    .rp-off { color: #7b8496; font-size: 16px; }
    .rp-count { display: block; font-weight: 400; font-size: 11px; color: #5c6578; }
    .rp-perm-key { display: block; font-size: 11px; color: #5c6578; }
    .rp-table input[type=checkbox] { width: 18px; height: 18px; cursor: pointer; accent-color: #b3863a; }
    .rp-actions { display: flex; gap: 10px; justify-content: space-between; align-items: center; padding: 14px; flex-wrap: wrap; }
    .rp-note { background: #fff8ec; border: 1px solid #ffe3b8; color: #8a5a00; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px; }
    .rp-scroll { overflow-x: auto; }
    .rp-badge { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 10px; font-size: 10.5px; font-weight: 500; vertical-align: middle; }
    .rp-badge-menu { background: #e8f8ee; color: #0d7a55; }
    .rp-badge-page { background: #eef1ff; color: #4a5bd4; }
    .rp-badge-web  { background: #f1f2f4; color: #7a828f; }
    .rp-legend { margin-top: 8px; font-size: 12px; }
    .rp-help { display: block; font-weight: 400; font-size: 11px; color: #5c6578; max-width: 160px; white-space: normal; margin: 2px auto 0; }
    .rp-tools { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; padding: 12px 14px; border-bottom: 1px solid #f0f1f3; }
    .rp-tools input[type=search] { max-width: 280px; }
    .rp-dirty { color: #b54708; font-size: 13px; display: none; }
    tr.rp-hide { display: none; }
</style>
@endpush

@section('content')
<div class="page-wrapper">
    <div class="content">

        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <span>{{ session('status') }}</span>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <span>{{ $errors->first() }}</span>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
            </div>
        @endif

        <div class="page-header">
            <div class="add-item d-flex">
                <div class="page-title">
                    <h4>{{ __('Roles & Permissions') }}</h4>
                    <h6>{{ __('Choose what each role can see and do. Only the Super Admin can change this.') }}</h6>
                </div>
            </div>
        </div>

        <div class="rp-note">
            {!! __('<strong>Super Admin</strong> always has full access and cannot be restricted. Tick a box to allow a role, untick to hide it. A saved change reaches each shop\'s computers on their next sync (about a minute when they are online).') !!}
            <div class="rp-legend">
                <span class="rp-badge rp-badge-menu">{{ __('Menu link') }}</span> {{ __('adds a link to the sidebar') }} &nbsp;
                <span class="rp-badge rp-badge-page">{{ __('Inside a page') }}</span> {{ __('unlocks a button or section on a page, no sidebar link') }}
            </div>
        </div>

        <form method="POST" action="{{ route('roles-permissions.update') }}" id="rp-form">
            @csrf
            @method('PUT')

            <div class="rp-card">
                <div class="rp-tools">
                    <input type="search" id="rp-search" onkeydown="if (event.key === 'Enter') event.preventDefault()" class="form-control form-control-sm" placeholder="{{ __('Find a permission, e.g. rates, refund …') }}">
                    <span class="text-muted small">{{ __('Copy') }}</span>
                    <select id="rp-copy-from" class="form-select form-select-sm w-auto" aria-label="{{ __('Copy from role') }}">
                        @foreach($roles as $role => $label)<option value="{{ $role }}">{{ $label }}</option>@endforeach
                    </select>
                    <span class="text-muted small">{{ __('to') }}</span>
                    <select id="rp-copy-to" class="form-select form-select-sm w-auto" aria-label="{{ __('Copy to role') }}">
                        @foreach($roles as $role => $label)<option value="{{ $role }}" @selected($loop->last)>{{ $label }}</option>@endforeach
                    </select>
                    <button type="button" id="rp-copy" class="btn btn-sm btn-outline-secondary">{{ __('Copy ticks') }}</button>
                    <span class="rp-dirty ms-auto" id="rp-dirty">{{ __('Not saved yet — press "Save changes".') }}</span>
                </div>
                <div class="rp-scroll">
                    <table class="rp-table">
                        <thead>
                            <tr>
                                <th>{{ __('Permission') }}</th>
                                <th>{{ __('Super Admin') }}<span class="rp-count">{{ __(':user_count user(s)', ['user_count' => $userCount['super_admin'] ?? 0]) }}</span></th>
                                @foreach($roles as $role => $label)
                                    <th>{{ $label }}<span class="rp-count">{{ __(':role user(s)', ['role' => $userCount[$role] ?? 0]) }} · <span class="rp-on" data-role="{{ $role }}"></span> {{ __('allowed') }}</span>
                                        @if(! empty($roleHelp[$role]))<span class="rp-help">{{ $roleHelp[$role] }}</span>@endif</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groups as $group => $items)
                                <tr class="rp-group" data-group="{{ \Illuminate\Support\Str::slug($group) }}">
                                    <td>{{ $group }}</td>
                                    <td class="rp-cell"></td>
                                    @foreach($roles as $role => $label)
                                        <td class="rp-cell">
                                            <label>
                                                <input type="checkbox" class="rp-group-toggle" data-role="{{ $role }}" data-group="{{ \Illuminate\Support\Str::slug($group) }}">
                                                {{ __('all') }}
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>

                                @foreach($items as $key => $text)
                                    @php
                                        $superOnly = in_array($key, config('permissions.super_only'), true);
                                        $surface   = config('permissions.surface')[$key] ?? null;
                                        $surfaceText = ['menu' => __('Menu link'), 'page' => __('Inside a page')][$surface] ?? null;
                                    @endphp
                                    <tr class="rp-row" data-group="{{ \Illuminate\Support\Str::slug($group) }}" data-text="{{ strtolower($group . ' ' . $text . ' ' . $key) }}">
                                        <td>
                                            {{ $text }}
                                            @if($surfaceText)<span class="rp-badge rp-badge-{{ $surface }}">{{ $surfaceText }}</span>@endif
                                            <span class="rp-perm-key">{{ $key }}@if($superOnly) &middot; {{ __('Super Admin only') }} @endif</span>
                                        </td>
                                        <td class="rp-cell"><span class="rp-locked" title="{{ __('Always allowed') }}">&#10003;</span></td>
                                        @foreach($roles as $role => $label)
                                            <td class="rp-cell">
                                                @if($superOnly)
                                                    <span class="rp-off" title="{{ __('Super Admin only') }}">&#10005;</span>
                                                @else
                                                    <input type="checkbox"
                                                           name="perm[{{ $role }}][{{ $key }}]" value="1"
                                                           data-role="{{ $role }}" data-group="{{ \Illuminate\Support\Str::slug($group) }}"
                                                           @checked($matrix[$role][$key] ?? false)>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="rp-actions">
                    <div class="d-flex gap-2 flex-wrap">
                        @foreach($roles as $role => $label)
                            <button type="submit" form="reset-{{ $role }}" class="btn btn-outline-secondary btn-sm"
                                    data-confirm="{{ __('Reset :label to the default permissions?', ['label' => $label]) }}">
                                {{ __('Reset :label', ['label' => $label]) }}
                            </button>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-submit">{{ __('Save changes') }}</button>
                </div>
            </div>
        </form>

        {{-- Reset forms live outside the main form (forms cannot be nested) --}}
        @foreach($roles as $role => $label)
            <form method="POST" action="{{ route('roles-permissions.reset') }}" id="reset-{{ $role }}" class="d-none">
                @csrf
                <input type="hidden" name="role" value="{{ $role }}">
            </form>
        @endforeach

    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('rp-form');
        if (!form) return;

        function cells(role, group) {
            return form.querySelectorAll('input[name^="perm["][data-role="' + role + '"][data-group="' + group + '"]');
        }
        function syncToggle(t) {
            var boxes = cells(t.dataset.role, t.dataset.group), all = boxes.length > 0;
            boxes.forEach(function (b) { if (!b.checked) all = false; });
            t.checked = all;
        }

        form.querySelectorAll('.rp-group-toggle').forEach(function (t) {
            syncToggle(t);
            t.addEventListener('change', function () {
                cells(t.dataset.role, t.dataset.group).forEach(function (b) { b.checked = t.checked; });
            });
        });
        // Count of ticks per role, in the header
        function counts() {
            form.querySelectorAll('.rp-on').forEach(function (el) {
                el.textContent = form.querySelectorAll('input[name^="perm["][data-role="' + el.dataset.role + '"]:checked').length;
            });
        }
        counts();
        form.addEventListener('change', function () {
            counts();
            document.getElementById('rp-dirty').style.display = 'inline';
        });

        // Search: show only matching rows (and their group heading)
        document.getElementById('rp-search').addEventListener('input', function () {
            var q = this.value.trim().toLowerCase(), shown = {};
            form.querySelectorAll('tr.rp-row').forEach(function (tr) {
                var hit = q === '' || tr.dataset.text.indexOf(q) !== -1;
                tr.classList.toggle('rp-hide', !hit);
                if (hit) shown[tr.dataset.group] = true;
            });
            form.querySelectorAll('tr.rp-group').forEach(function (tr) {
                tr.classList.toggle('rp-hide', !shown[tr.dataset.group]);
            });
        });

        // Copy every tick of one role to another (then Save)
        document.getElementById('rp-copy').addEventListener('click', function () {
            var from = document.getElementById('rp-copy-from').value, to = document.getElementById('rp-copy-to').value;
            if (from === to) return;
            form.querySelectorAll('input[name^="perm["][data-role="' + to + '"]').forEach(function (b) {
                var src = form.querySelector('input[name="' + b.name.replace('perm[' + to + ']', 'perm[' + from + ']') + '"]');
                b.checked = !!(src && src.checked);
            });
            form.querySelectorAll('.rp-group-toggle[data-role="' + to + '"]').forEach(syncToggle);
            form.dispatchEvent(new Event('change'));
        });

        form.querySelectorAll('input[name^="perm["]').forEach(function (b) {
            b.addEventListener('change', function () {
                var t = form.querySelector('.rp-group-toggle[data-role="' + b.dataset.role + '"][data-group="' + b.dataset.group + '"]');
                if (t) syncToggle(t);
            });
        });
    })();
</script>
@endpush

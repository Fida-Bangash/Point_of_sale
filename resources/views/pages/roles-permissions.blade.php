@extends('layouts.app')

@section('title', 'Roles & Permissions')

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
    .rp-locked { color: #28c76f; font-size: 18px; }
    .rp-off { color: #c4c9d0; font-size: 16px; }
    .rp-count { display: block; font-weight: 400; font-size: 11px; color: #8a92a0; }
    .rp-perm-key { display: block; font-size: 11px; color: #9aa1ad; }
    .rp-table input[type=checkbox] { width: 18px; height: 18px; cursor: pointer; accent-color: #ff9f43; }
    .rp-actions { display: flex; gap: 10px; justify-content: space-between; align-items: center; padding: 14px; flex-wrap: wrap; }
    .rp-note { background: #fff8ec; border: 1px solid #ffe3b8; color: #8a5a00; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px; }
    .rp-scroll { overflow-x: auto; }
    .rp-badge { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 10px; font-size: 10.5px; font-weight: 500; vertical-align: middle; }
    .rp-badge-menu { background: #e8f8ee; color: #1a8f4c; }
    .rp-badge-page { background: #eef1ff; color: #4a5bd4; }
    .rp-badge-web  { background: #f1f2f4; color: #7a828f; }
    .rp-legend { margin-top: 8px; font-size: 12px; }
</style>
@endpush

@section('content')
<div class="page-wrapper">
    <div class="content">

        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <span>{{ session('status') }}</span>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <span>{{ $errors->first() }}</span>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="page-header">
            <div class="add-item d-flex">
                <div class="page-title">
                    <h4>Roles &amp; Permissions</h4>
                    <h6>Choose what each role can see and do. Only the Super Admin can change this.</h6>
                </div>
            </div>
        </div>

        <div class="rp-note">
            <strong>Super Admin</strong> always has full access and cannot be restricted.
            Tick a box to allow a role, untick to hide it. A saved change reaches each shop's computers on their next
            sync (about a minute when they are online).
            <div class="rp-legend">
                <span class="rp-badge rp-badge-menu">Menu link</span> adds a link to the sidebar &nbsp;
                <span class="rp-badge rp-badge-page">Inside a page</span> unlocks a button or section on a page, no sidebar link
            </div>
        </div>

        <form method="POST" action="{{ route('roles-permissions.update') }}" id="rp-form">
            @csrf
            @method('PUT')

            <div class="rp-card">
                <div class="rp-scroll">
                    <table class="rp-table">
                        <thead>
                            <tr>
                                <th>Permission</th>
                                <th>Super Admin<span class="rp-count">{{ $userCount['super_admin'] ?? 0 }} user(s)</span></th>
                                @foreach($roles as $role => $label)
                                    <th>{{ $label }}<span class="rp-count">{{ $userCount[$role] ?? 0 }} user(s)</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groups as $group => $items)
                                <tr class="rp-group">
                                    <td>{{ $group }}</td>
                                    <td class="rp-cell"></td>
                                    @foreach($roles as $role => $label)
                                        <td class="rp-cell">
                                            <label>
                                                <input type="checkbox" class="rp-group-toggle" data-role="{{ $role }}" data-group="{{ \Illuminate\Support\Str::slug($group) }}">
                                                all
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>

                                @foreach($items as $key => $text)
                                    @php
                                        $superOnly = in_array($key, config('permissions.super_only'), true);
                                        $surface   = config('permissions.surface')[$key] ?? null;
                                        $surfaceText = ['menu' => 'Menu link', 'page' => 'Inside a page'][$surface] ?? null;
                                    @endphp
                                    <tr>
                                        <td>
                                            {{ $text }}
                                            @if($surfaceText)<span class="rp-badge rp-badge-{{ $surface }}">{{ $surfaceText }}</span>@endif
                                            <span class="rp-perm-key">{{ $key }}@if($superOnly) &middot; Super Admin only @endif</span>
                                        </td>
                                        <td class="rp-cell"><span class="rp-locked" title="Always allowed">&#10003;</span></td>
                                        @foreach($roles as $role => $label)
                                            <td class="rp-cell">
                                                @if($superOnly)
                                                    <span class="rp-off" title="Super Admin only">&#10005;</span>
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
                                    onclick="return confirm('Reset {{ $label }} to the default permissions?')">
                                Reset {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-submit">Save changes</button>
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
        form.querySelectorAll('input[name^="perm["]').forEach(function (b) {
            b.addEventListener('change', function () {
                var t = form.querySelector('.rp-group-toggle[data-role="' + b.dataset.role + '"][data-group="' + b.dataset.group + '"]');
                if (t) syncToggle(t);
            });
        });
    })();
</script>
@endpush

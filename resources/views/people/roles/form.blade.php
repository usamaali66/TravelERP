@extends('layouts.app')
@section('title', $role->exists ? 'Edit role' : 'Add role')

@section('content')
    <x-page-header :title="$role->exists ? 'Edit role' : 'Add role'" :crumbs="['Roles' => route('people.roles.index'), ($role->exists ? $role->name : 'Add') => null]" />

    <form method="POST" action="{{ $role->exists ? route('people.roles.update', $role->id) : route('people.roles.store') }}" class="stack" id="role-form">
        @csrf
        @if ($role->exists)
            @method('PUT')
        @endif

        <x-card>
            <div class="c-form-grid">
                <x-form.input name="name" label="Role name" :value="$role->name" :required="true" maxlength="80" autofocus />
                <div class="alert alert-info">
                    <x-icon name="info" />
                    <span>Ticking Create, Edit, Update or Delete also ticks View. Ticking Update also ticks Edit. Greyed-out switches are not used by that module. Changes apply to this role's users on their next request.</span>
                </div>
            </div>
        </x-card>

        <x-card title="Permissions" subtitle="One row per module. Data scope decides whose records the role sees." :flush="true">
            <div class="table-scroll perm-scroll">
                <table class="perm-grid" aria-label="Permission grid">
                    <thead>
                        <tr>
                            <th scope="col">Module</th>
                            <th scope="col" class="perm-all">
                                <label class="perm-cell" title="Select every switch">
                                    <input type="checkbox" data-perm-all aria-label="Select all switches">
                                    <span></span>
                                </label>
                                All
                            </th>
                            @foreach ($switches as $switch)
                                <th scope="col">
                                    <label class="perm-cell" title="Select the {{ $switch->label() }} column">
                                        <input type="checkbox" data-perm-column="{{ $switch->value }}" aria-label="Select all {{ $switch->label() }}">
                                        <span></span>
                                    </label>
                                    {{ $switch->label() }}
                                </th>
                            @endforeach
                            <th scope="col">Data scope</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group => $features)
                            <tr class="perm-group"><th colspan="{{ count($switches) + 3 }}" scope="colgroup">{{ $group }}</th></tr>
                            @foreach ($features as $key => $feature)
                                @php($row = old('grid.'.$key, $grid[$key] ?? []))
                                <tr data-perm-row="{{ $key }}">
                                    <th scope="row">{{ $feature['label'] }}</th>
                                    <td>
                                        <label class="perm-cell">
                                            <input type="checkbox" data-perm-row-all aria-label="Select all for {{ $feature['label'] }}">
                                            <span></span>
                                        </label>
                                    </td>
                                    @foreach ($switches as $switch)
                                        @php($used = in_array($switch->value, $feature['switches'], true))
                                        <td>
                                            <label @class(['perm-cell', 'is-disabled' => ! $used])>
                                                <input type="checkbox" name="grid[{{ $key }}][{{ $switch->value }}]" value="1"
                                                    data-perm-switch="{{ $switch->value }}"
                                                    aria-label="{{ $feature['label'] }}: {{ $switch->label() }}"
                                                    @checked($used && ! empty($row[$switch->value]))
                                                    @disabled(! $used)>
                                                <span></span>
                                            </label>
                                        </td>
                                    @endforeach
                                    <td>
                                        <label class="sr-only" for="scope-{{ $key }}">Data scope for {{ $feature['label'] }}</label>
                                        <select id="scope-{{ $key }}" name="grid[{{ $key }}][scope]" class="perm-scope">
                                            @foreach ($scopes as $scope)
                                                <option value="{{ $scope->value }}" @selected(($row['scope'] ?? 'own') === $scope->value)>{{ $scope->label() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <div class="glass-card sticky-actions">
            <span class="muted">{{ $role->exists ? 'Saving replaces the whole grid for this role.' : 'The new role starts with the switches you tick here.' }}</span>
            <div class="row">
                <x-button variant="secondary" :href="route('people.roles.index')">Cancel</x-button>
                <x-button type="submit" icon="check">{{ $role->exists ? 'Save role' : 'Add role' }}</x-button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        /* Permission grid: dependency auto-ticks (flash once), "select all" per row and per column with a short cascade. */
        (function () {
            var form = document.getElementById('role-form');
            if (!form) { return; }
            var rows = Array.prototype.slice.call(form.querySelectorAll('[data-perm-row]'));
            var box = function (row, name) { return row.querySelector('[data-perm-switch="' + name + '"]:not(:disabled)'); };

            function flash(input) {
                var cell = input.closest('.perm-cell');
                if (window.YF && YF.anim) { YF.anim.restart(cell, 'is-auto'); }
            }

            function set(input, on, auto) {
                if (!input || input.checked === on) { return; }
                input.checked = on;
                if (auto) { flash(input); }
            }

            function applyRules(row, changed) {
                var view = box(row, 'view'), edit = box(row, 'edit'), update = box(row, 'update');
                var others = ['create', 'edit', 'update', 'delete'].map(function (n) { return box(row, n); }).filter(Boolean);
                if (changed && changed === view && !view.checked) {
                    // Nothing works without View.
                    others.forEach(function (o) { set(o, false, true); });
                }
                if (changed && changed === edit && edit && !edit.checked) { set(update, false, true); }
                if (update && update.checked) { set(edit, true, true); }
                if (others.some(function (o) { return o.checked; })) { set(view, true, true); }
                syncRow(row);
            }

            function syncRow(row) {
                var inputs = Array.prototype.slice.call(row.querySelectorAll('[data-perm-switch]:not(:disabled)'));
                var all = row.querySelector('[data-perm-row-all]');
                all.checked = inputs.length > 0 && inputs.every(function (i) { return i.checked; });
            }

            function syncColumns() {
                form.querySelectorAll('[data-perm-column]').forEach(function (head) {
                    var inputs = Array.prototype.slice.call(form.querySelectorAll('[data-perm-switch="' + head.getAttribute('data-perm-column') + '"]:not(:disabled)'));
                    head.checked = inputs.length > 0 && inputs.every(function (i) { return i.checked; });
                });
                var every = Array.prototype.slice.call(form.querySelectorAll('[data-perm-switch]:not(:disabled)'));
                form.querySelector('[data-perm-all]').checked = every.every(function (i) { return i.checked; });
            }

            function cascade(inputs, on) {
                inputs.forEach(function (input, i) {
                    setTimeout(function () {
                        set(input, on, false);
                        if (window.YF && YF.anim) { YF.anim.restart(input.closest('.perm-cell'), 'is-auto'); }
                        if (i === inputs.length - 1) { rows.forEach(function (r) { applyRules(r, null); }); syncColumns(); }
                    }, (window.YF && YF.anim && !YF.anim.isOff()) ? i * 22 : 0);
                });
                if (!inputs.length) { syncColumns(); }
            }

            form.addEventListener('change', function (e) {
                var target = e.target;
                if (target.matches('[data-perm-switch]')) {
                    applyRules(target.closest('[data-perm-row]'), target);
                    syncColumns();
                } else if (target.matches('[data-perm-row-all]')) {
                    cascade(Array.prototype.slice.call(target.closest('[data-perm-row]').querySelectorAll('[data-perm-switch]:not(:disabled)')), target.checked);
                } else if (target.matches('[data-perm-column]')) {
                    cascade(Array.prototype.slice.call(form.querySelectorAll('[data-perm-switch="' + target.getAttribute('data-perm-column') + '"]:not(:disabled)')), target.checked);
                } else if (target.matches('[data-perm-all]')) {
                    cascade(Array.prototype.slice.call(form.querySelectorAll('[data-perm-switch]:not(:disabled)')), target.checked);
                }
            });

            rows.forEach(syncRow);
            syncColumns();
        })();
    </script>
@endpush

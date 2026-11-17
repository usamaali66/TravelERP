@extends('layouts.app')
@section('title', 'Lookups')

@section('content')
    <x-page-header title="Lookups" :crumbs="['Lookups' => null]">
        @perm('lookup', 'create')
            <x-button icon="plus" :href="route('admin.lookups.create', ['group' => $active])" id="add-lookup">Add value</x-button>
        @endperm
    </x-page-header>

    <x-card data-tabs-scope>
        <p class="c-section-copy" style="margin-top:0">Dropdown lists used across the portal. Add, rename, reorder (drag a row) or deactivate values here. No code change is needed.</p>

        <x-tabs :tabs="collect($groups)->mapWithKeys(fn ($label, $key) => ['list-'.$key => ['label' => $label, 'count' => ($values[$key] ?? collect())->count()]])->all()" :active="'list-'.$active" />

        @foreach ($groups as $group => $label)
            @php($rows = $values[$group] ?? collect())
            <section class="tab-panel" id="list-{{ $group }}" role="tabpanel" aria-labelledby="tab-list-{{ $group }}" @if ($group !== $active) hidden @endif>
                @if ($rows->isEmpty())
                    <x-empty-state title="This list is empty" text="Add the first value for this list.">
                        @perm('lookup', 'create')
                            <x-button icon="plus" :href="route('admin.lookups.create', ['group' => $group])">Add value</x-button>
                        @endperm
                    </x-empty-state>
                @else
                    <div class="table-scroll">
                        <table class="c-table" style="min-width:560px">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:44px"><span class="sr-only">Drag to reorder</span></th>
                                    <th scope="col">Label</th>
                                    <th scope="col">Key</th>
                                    <th scope="col">Status</th>
                                    <th scope="col"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody class="stagger-rows" data-sortable="{{ $group }}" @perm('lookup', 'update') data-sortable-url="{{ route('admin.lookups.reorder') }}" @endperm>
                                @foreach ($rows as $row)
                                    <tr data-id="{{ $row->id }}" @perm('lookup', 'update') draggable="true" @endperm>
                                        <td>@perm('lookup', 'update')<span class="drag-handle" title="Drag to reorder"><x-icon name="grip" /></span>@endperm</td>
                                        <td><strong>{{ $row->label }}</strong></td>
                                        <td class="muted">{{ $row->key }}</td>
                                        <td><x-badge :status="$row->is_active ? 'success' : 'neutral'">{{ $row->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                                        <td>
                                            <div class="c-row-actions">
                                                @perm('lookup', 'edit')
                                                    <a class="secondary-button" href="{{ route('admin.lookups.edit', $row->id) }}">Edit</a>
                                                @endperm
                                                @perm('lookup', 'delete')
                                                    <a class="secondary-button is-danger" href="{{ route('admin.lookups.delete', $row->id) }}">Delete</a>
                                                @endperm
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    </x-card>
@endsection

@push('scripts')
    <script>
        /* Lookups: drag a row to reorder; the row settles into place and the order is saved. */
        (function () {
            var dragging = null;

            document.querySelectorAll('[data-sortable-url]').forEach(function (body) {
                body.addEventListener('dragstart', function (e) {
                    dragging = e.target.closest('tr');
                    if (!dragging) { return; }
                    dragging.classList.add('is-dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', dragging.getAttribute('data-id'));
                });
                body.addEventListener('dragover', function (e) {
                    if (!dragging || dragging.parentNode !== body) { return; }
                    e.preventDefault();
                    var over = e.target.closest('tr');
                    if (!over || over === dragging) { return; }
                    var rect = over.getBoundingClientRect();
                    body.insertBefore(dragging, (e.clientY - rect.top) > rect.height / 2 ? over.nextSibling : over);
                });
                body.addEventListener('dragend', function () {
                    if (!dragging) { return; }
                    var row = dragging;
                    dragging = null;
                    row.classList.remove('is-dragging');
                    YF.anim.restart(row, 'settle');
                    var ids = Array.prototype.map.call(body.querySelectorAll('tr[data-id]'), function (tr) { return parseInt(tr.getAttribute('data-id'), 10); });
                    YF.request(body.getAttribute('data-sortable-url'), { method: 'POST', body: { group: body.getAttribute('data-sortable'), ids: ids } }).then(function (res) {
                        if (res.ok) { YF.toast('Order saved'); }
                    });
                });
            });

            // The "Add value" button follows the tab that is open.
            var add = document.getElementById('add-lookup');
            document.querySelectorAll('[role="tab"]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    if (add) { add.href = add.href.replace(/group=[^&]*/, 'group=' + tab.getAttribute('aria-controls').replace('list-', '')); }
                });
            });
        })();
    </script>
@endpush

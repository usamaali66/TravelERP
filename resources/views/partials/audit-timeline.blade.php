{{-- Audit entries as a timeline that fades in in sequence; each entry's diff expands smoothly. Read-only by design. --}}
@if ($entries->isEmpty())
    <p class="muted">{{ $empty ?? 'No history yet.' }}</p>
@else
    <div class="timeline" data-anim-stagger>
        @foreach ($entries as $entry)
            @php
                $changes = array_unique([...array_keys($entry->old_values ?? []), ...array_keys($entry->new_values ?? [])]);
            @endphp
            <article class="timeline-item">
                <strong>{{ ucfirst(str_replace('_', ' ', $entry->event)) }}@if ($entry->auditable_label) · {{ $entry->auditable_label }}@endif</strong>
                <small>
                    {{ $entry->user_name ?? 'System' }}@if ($entry->role_name) ({{ $entry->role_name }})@endif
                    · {{ fmt_datetime($entry->created_at) }}
                    @if ($entry->ip_address) · IP {{ $entry->ip_address }} @endif
                </small>
                @if ($changes !== [])
                    <details class="diff">
                        <summary>{{ count($changes) }} {{ \Illuminate\Support\Str::plural('field', count($changes)) }} changed</summary>
                        <div class="table-scroll">
                            <table class="diff-table">
                                <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                                <tbody>
                                    @foreach ($changes as $field)
                                        @php
                                            $old = $entry->old_values[$field] ?? null;
                                            $new = $entry->new_values[$field] ?? null;
                                            $show = fn ($value) => $value === null || $value === '' ? '—' : (is_scalar($value) ? \Illuminate\Support\Str::limit((string) $value, 160) : json_encode($value));
                                        @endphp
                                        <tr>
                                            <td>{{ str_replace('_', ' ', $field) }}</td>
                                            <td class="diff-old">{{ $show($old) }}</td>
                                            <td class="diff-new">{{ $show($new) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </article>
        @endforeach
    </div>
@endif

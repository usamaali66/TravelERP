@extends('layouts.app')
@section('title', 'Attendance')

@section('content')
    <x-page-header title="Attendance" :crumbs="['Attendance' => null]" />

    <div class="alert alert-info mb"><x-icon name="info" /><span>Attendance records itself: the first sign-in of the day is the check-in and sign-out is the check-out. Late = after shift start + {{ setting('late_grace_minutes', 0) }} minutes. Times are in {{ \App\Support\Settings::attendanceTimezone() }}.</span></div>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('people.attendance.index')">
            @if ($people->isNotEmpty())
                <label class="c-filter"><span>Person</span>
                    <select name="person"><option value="">Everyone</option>
                        @foreach ($people as $id => $name)<option value="{{ $id }}" @selected((string) request('person') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ request('to') }}"></label>
            <label class="check-row"><input type="checkbox" name="late" value="1" @checked(request('late'))><span>Only late</span></label>
            <label class="check-row"><input type="checkbox" name="early" value="1" @checked(request('early'))><span>Only left early</span></label>
        </x-filters>

        <x-table :rows="$rows" empty="No attendance yet" emptyText="Rows appear as staff sign in." minWidth="760">
            <x-slot:head><x-th>Date</x-th><x-th>Person</x-th><x-th>Check-in</x-th><x-th>Check-out</x-th><x-th>Day</x-th><x-th>Flags</x-th></x-slot:head>
            @foreach ($rows as $row)
                @php
                    $shiftStart = substr((string) $row->user?->shift_start, 0, 5) ?: '09:00';
                    $shiftEnd = substr((string) $row->user?->shift_end, 0, 5) ?: '18:00';
                    $toMinutes = fn ($t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
                    // Overnight shifts (end at or before start) run past midnight: times after midnight count from the next day.
                    $overnight = $toMinutes($shiftEnd) <= $toMinutes($shiftStart);
                    $onShift = fn ($t) => $overnight && $toMinutes($t) < $toMinutes($shiftStart) ? $toMinutes($t) + 1440 : $toMinutes($t);
                    $span = max(1, $onShift($shiftEnd) - $toMinutes($shiftStart));
                    $left = max(0, min(100, ($onShift(substr($row->check_in, 0, 5)) - $toMinutes($shiftStart)) / $span * 100));
                    $right = $row->check_out ? max(0, min(100, ($onShift(substr($row->check_out, 0, 5)) - $toMinutes($shiftStart)) / $span * 100)) : $left + 2;
                @endphp
                <tr>
                    <td class="nowrap">{{ fmt_date($row->date) }}</td>
                    <td>{{ $row->user?->name }}</td>
                    <td>{{ fmt_time($row->check_in) }}</td>
                    <td>{{ fmt_time($row->check_out) }}</td>
                    <td style="min-width:160px">
                        <span class="day-bar" title="Shift {{ $shiftStart }}–{{ $shiftEnd }}">
                            <span class="timeline-fill" style="left: {{ $left }}%; width: {{ max(2, $right - $left) }}%"></span>
                        </span>
                    </td>
                    <td class="row" style="gap:6px">
                        @if ($row->is_late)<x-badge status="warning" class="chip-shake">Late</x-badge>@endif
                        @if ($row->left_early)<x-badge status="danger" class="chip-shake">Left early</x-badge>@endif
                        @if (! $row->is_late && ! $row->left_early)<x-badge status="success">On time</x-badge>@endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection

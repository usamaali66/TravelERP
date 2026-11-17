@extends('layouts.app')
@section('title', 'Salary slips')

@section('content')
    <x-page-header title="Salary slips" :crumbs="['Finance' => null, 'Salary slips' => null]">
        @perm('salary', 'create')
            <x-button icon="plus" :href="route('people.salaries.create')">Generate slip</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('people.salaries.index')">
            <label class="c-filter"><span>Employee</span>
                <select name="person"><option value="">Everyone</option>
                    @foreach ($people as $id => $name)<option value="{{ $id }}" @selected((string) request('person') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </label>
            <label class="c-filter"><span>Year</span><input type="number" name="year" value="{{ request('year') }}" min="2020" max="2100"></label>
        </x-filters>
        <x-table :rows="$rows" empty="No slips yet" emptyText="Generate the first salary slip." minWidth="820">
            <x-slot:head><x-th>Month</x-th><x-th>Employee</x-th><x-th numeric>Total in</x-th><x-th numeric>Total out</x-th><x-th numeric>Net PKR</x-th><x-th numeric>Net GBP</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
            @foreach ($rows as $salary)
                <tr>
                    <td>{{ $salary->periodLabel() }}</td>
                    <td><strong>{{ $salary->user?->name }}</strong></td>
                    <td class="num">{{ money($salary->total_in, 'PKR', 0) }}</td>
                    <td class="num">{{ money($salary->total_out, 'PKR', 0) }}</td>
                    <td class="num"><strong>{{ money($salary->net_pkr, 'PKR', 0) }}</strong></td>
                    <td class="num">{{ $salary->net_gbp !== null ? money($salary->net_gbp) : '—' }}</td>
                    <td><div class="c-row-actions">
                        <a class="secondary-button" href="{{ route('people.salaries.show', $salary->id) }}">View</a>
                        <a class="secondary-button" href="{{ route('people.salaries.print', $salary->id) }}" data-no-bar>PDF</a>
                        @perm('salary', 'delete')<a class="secondary-button is-danger" href="{{ route('people.salaries.delete', $salary->id) }}">Delete</a>@endperm
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection

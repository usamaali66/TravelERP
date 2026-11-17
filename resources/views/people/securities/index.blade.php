@extends('layouts.app')
@section('title', 'Security deposits')

@section('content')
    <x-page-header title="Security deposits" :crumbs="['Finance' => null, 'Securities' => null]" />

    <x-card :flush="true" class="c-resource">
        <x-table :rows="$rows" empty="No accounts" emptyText="An account is created automatically for every employee." minWidth="720">
            <x-slot:head><x-th>Employee</x-th><x-th numeric>Monthly</x-th><x-th numeric>Months withheld</x-th><x-th numeric>Paid back</x-th><x-th numeric>Balance</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
            @foreach ($rows as $deposit)
                <tr>
                    <td><strong>{{ $deposit->user?->name }}</strong></td>
                    <td class="num">{{ money($deposit->user?->security_amount ?? 0, 'PKR', 0) }}</td>
                    <td class="num">{{ $deposit->months_deducted }}</td>
                    <td class="num">{{ money($deposit->paid_total, 'PKR', 0) }}</td>
                    <td class="num"><strong>{{ money($deposit->balance, 'PKR', 0) }}</strong></td>
                    <td><div class="c-row-actions">@perm('security_deposit', 'edit')<a class="secondary-button" href="{{ route('people.securities.edit', $deposit->id) }}">Open / pay back</a>@endperm</div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection

@extends('layouts.app')
@section('title', 'Import statement')

@section('content')
    <x-page-header title="Import statement" :crumbs="['Bank reconciliation' => route('finance.reconciliation.index'), 'Import' => null]" />

    @if (! $preview)
        <x-card subtitle="Upload the CSV export of the bank statement. You will see the first rows and choose which column is which.">
            <form method="POST" action="{{ route('finance.bank-imports.preview') }}" enctype="multipart/form-data" class="c-form">
                @csrf
                <div class="c-form-grid">
                    <x-form.select name="bank_account_id" label="Bank account" :options="$accounts->all()" :value="$selected" :required="true" />
                    <x-form.file name="file" label="CSV file" accept=".csv,.txt" hint="CSV · up to 5 MB" :required="true" />
                </div>
                <div class="c-form-footer"><span></span><x-button type="submit" icon="eye">Preview</x-button></div>
            </form>
        </x-card>
    @else
        <x-card :title="'Preview · '.$preview['name']" subtitle="First rows of the file. Choose the columns, the date format and whether the first row is a header.">
            <div class="table-scroll mb">
                <table class="c-table" style="min-width: 600px">
                    <thead><tr>@for ($c = 0; $c < $preview['columns']; $c++)<th>Column {{ $c + 1 }}</th>@endfor</tr></thead>
                    <tbody>
                        @foreach (array_slice($preview['rows'], 0, 20) as $row)
                            <tr>@for ($c = 0; $c < $preview['columns']; $c++)<td>{{ $row[$c] ?? '' }}</td>@endfor</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('finance.bank-imports.store') }}" class="c-form">
                @csrf
                <input type="hidden" name="bank_account_id" value="{{ $selected }}">
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                <input type="hidden" name="original_name" value="{{ $preview['name'] }}">
                @php($columns = collect(range(0, $preview['columns'] - 1))->mapWithKeys(fn ($c) => [$c => 'Column '.($c + 1)])->all())
                <div class="c-form-grid cols-3">
                    <x-form.select name="date" label="Date column" :options="$columns" :value="0" :required="true" :placeholder="false" />
                    <x-form.select name="date_format" label="Date format" :options="\App\Services\Reconciliation\StatementImporter::DATE_FORMATS" value="d/m/Y" :required="true" :placeholder="false" />
                    <x-form.select name="description" label="Description column" :options="$columns" placeholder="None" />
                    <x-form.select name="reference" label="Reference column" :options="$columns" placeholder="None" />
                    <x-form.select name="amount" label="Amount column" :options="$columns" placeholder="Use credit / debit" hint="Positive = money in." />
                    <x-form.select name="credit" label="Credit column" :options="$columns" placeholder="None" />
                    <x-form.select name="debit" label="Debit column" :options="$columns" placeholder="None" />
                    <div class="span-full"><x-form.checkbox name="has_header" label="The first row is a header" :checked="true" :switch="true" /></div>
                </div>
                <div class="c-form-footer">
                    <span>Duplicate lines (same date, amount and reference) are skipped.</span>
                    <div class="row">
                        <x-button variant="secondary" :href="route('finance.bank-imports.create')">Start again</x-button>
                        <x-button type="submit" icon="upload">Import</x-button>
                    </div>
                </div>
            </form>
        </x-card>
    @endif
@endsection

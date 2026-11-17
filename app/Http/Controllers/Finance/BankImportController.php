<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Services\Reconciliation\StatementImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CSV import: upload → preview 20 rows → map columns and date format → import.
 */
class BankImportController extends Controller
{
    public function __construct(private readonly StatementImporter $importer) {}

    public function create(Request $request): View
    {
        return view('finance.reconciliation.import', [
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->label()]),
            'selected' => $request->integer('account') ?: null,
            'preview' => null,
        ]);
    }

    public function preview(Request $request): View
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')],
            'file' => ['required', 'file', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel', 'max:5120'],
        ]);

        $token = Str::random(32).'.csv';
        $request->file('file')->storeAs('statement-imports', $token, 'local');
        $rows = $this->importer->read(Storage::disk('local')->path('statement-imports/'.$token), 21);

        return view('finance.reconciliation.import', [
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->label()]),
            'selected' => (int) $data['bank_account_id'],
            'preview' => [
                'token' => $token,
                'name' => $request->file('file')->getClientOriginalName(),
                'rows' => $rows,
                'columns' => max(array_map('count', $rows ?: [[]])),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')],
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32}\.csv$/'],
            'original_name' => ['required', 'string', 'max:250'],
            'date' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'integer', 'min:0'],
            'reference' => ['nullable', 'integer', 'min:0'],
            'amount' => ['nullable', 'integer', 'min:0'],
            'credit' => ['nullable', 'integer', 'min:0'],
            'debit' => ['nullable', 'integer', 'min:0'],
            'date_format' => ['required', Rule::in(array_keys(StatementImporter::DATE_FORMATS))],
            'has_header' => ['nullable', 'boolean'],
        ]);

        $path = 'statement-imports/'.$data['token'];
        abort_unless(Storage::disk('local')->exists($path), 404);

        $result = $this->importer->import(
            BankAccount::query()->findOrFail((int) $data['bank_account_id']),
            Storage::disk('local')->path($path),
            $data['original_name'],
            [...array_map(fn ($v) => $v === null ? null : (int) $v, array_intersect_key($data, array_flip(['date', 'description', 'reference', 'amount', 'credit', 'debit']))), 'date_format' => $data['date_format'], 'has_header' => (bool) ($data['has_header'] ?? false)],
            $this->user(),
        );
        Storage::disk('local')->delete($path);

        return redirect()->route('finance.reconciliation.index', ['account' => $data['bank_account_id']])
            ->with('toast', ['type' => 'success', 'message' => "Imported {$result['imported']} line(s), skipped {$result['skipped']} duplicate(s)."]);
    }

    public function delete(int $id): View
    {
        $import = BankStatementImport::query()->withCount('lines')->findOrFail($id);

        return view('crud.delete', [
            'routeBase' => 'finance.bank-imports', 'singular' => 'Import', 'plural' => 'Bank reconciliation', 'titleAttribute' => 'original_name',
            'record' => $import,
            'indexUrl' => route('finance.reconciliation.index'), 'cancelUrl' => route('finance.reconciliation.index'),
            'blocked' => $import->lines()->where('status', 'matched')->exists() ? 'Some lines of this import are matched. Unmatch them first.' : null,
            'summary' => ['File' => $import->original_name, 'Lines' => (string) $import->lines_count, 'Imported' => fmt_datetime($import->created_at)],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $import = BankStatementImport::query()->findOrFail($id);

        if ($import->lines()->where('status', 'matched')->exists()) {
            return redirect()->route('finance.bank-imports.delete', $id)->with('toast', ['type' => 'error', 'message' => 'Unmatch the matched lines first.']);
        }

        DB::transaction(fn () => $import->delete());

        return $this->done('finance.reconciliation.index', 'Import removed');
    }
}

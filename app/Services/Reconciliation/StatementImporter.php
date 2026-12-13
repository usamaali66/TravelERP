<?php

namespace App\Services\Reconciliation;

use App\Enums\BankLineStatus;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CSV statement import: preview the first rows, map the columns, import. Duplicate lines
 * (same account, date, amount and reference) are skipped,
 * as are withdrawals that were already typed by hand (same account, date and amount).
 */
class StatementImporter
{
    public const DATE_FORMATS = ['d/m/Y' => 'DD/MM/YYYY', 'Y-m-d' => 'YYYY-MM-DD', 'm/d/Y' => 'MM/DD/YYYY', 'd-m-Y' => 'DD-MM-YYYY', 'd.m.Y' => 'DD.MM.YYYY'];

    /**
     * @return list<list<string>>
     */
    public function read(string $path, int $limit = 0): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be read.']);
        }

        $first = fgets($handle) ?: '';
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($handle);

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($row === [null]) {
                continue;
            }
            $rows[] = array_map(fn ($cell) => trim((string) $cell, " \t\n\r\0\x0B\xEF\xBB\xBF"), $row);
            if ($limit > 0 && count($rows) >= $limit) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array{date: int, description?: ?int, reference?: ?int, amount?: ?int, credit?: ?int, debit?: ?int, date_format: string, has_header?: bool}  $map
     * @return array{import: BankStatementImport, imported: int, skipped: int}
     */
    public function import(BankAccount $account, string $path, string $originalName, array $map, User $actor): array
    {
        $rows = $this->read($path);
        if (! empty($map['has_header'])) {
            array_shift($rows);
        }

        if (! isset($map['amount']) && ! isset($map['credit']) && ! isset($map['debit'])) {
            throw ValidationException::withMessages(['amount' => 'Map an amount column, or the credit and debit columns.']);
        }

        return DB::transaction(function () use ($account, $rows, $originalName, $map, $actor): array {
            $import = BankStatementImport::query()->create([
                'bank_account_id' => $account->id,
                'original_name' => mb_substr($originalName, 0, 250),
                'rows_total' => count($rows),
                'imported_by' => $actor->id,
            ]);
            $imported = 0;
            $skipped = 0;
            $seenWithdrawals = [];

            foreach ($rows as $number => $row) {
                $date = $this->date($row[$map['date']] ?? '', $map['date_format']);
                $amount = $this->amount($row, $map);

                if ($date === null || $amount === null) {
                    throw ValidationException::withMessages(['file' => 'Row '.($number + 1 + (! empty($map['has_header']) ? 1 : 0)).' has no valid date or amount. Check the column mapping and the date format.']);
                }

                // A withdrawal already typed by hand (same day, same amount) is not counted twice.
                if ((float) $amount < 0) {
                    $typed = BankStatementLine::query()
                        ->where('bank_account_id', $account->id)
                        ->where('is_withdrawal', true)
                        ->whereDate('line_date', $date)
                        ->where('amount', $amount)
                        ->whereNotIn('id', $seenWithdrawals)
                        ->value('id');

                    if ($typed !== null) {
                        $seenWithdrawals[] = $typed;
                        $skipped++;

                        continue;
                    }
                }

                $reference = isset($map['reference']) ? mb_substr($row[$map['reference']] ?? '', 0, 250) : null;
                $duplicate = BankStatementLine::query()
                    ->where('bank_account_id', $account->id)
                    ->whereDate('line_date', $date)
                    ->where('amount', $amount)
                    ->where('reference', $reference)
                    ->exists();

                if ($duplicate) {
                    $skipped++;

                    continue;
                }

                BankStatementLine::query()->create([
                    'bank_account_id' => $account->id,
                    'import_id' => $import->id,
                    'line_date' => $date,
                    'description' => isset($map['description']) ? mb_substr($row[$map['description']] ?? '', 0, 500) : null,
                    'reference' => $reference,
                    'amount' => $amount,
                    'status' => BankLineStatus::Unmatched,
                ]);
                $imported++;
            }

            $import->update(['rows_imported' => $imported, 'rows_skipped' => $skipped]);

            return ['import' => $import, 'imported' => $imported, 'skipped' => $skipped];
        });
    }

    private function date(string $value, string $format): ?string
    {
        try {
            $date = Carbon::createFromFormat('!'.$format, trim($value));

            return $date?->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, mixed>  $map
     */
    private function amount(array $row, array $map): ?string
    {
        $clean = fn (?string $value): ?string => $value === null || trim($value) === '' ? null : preg_replace('/[^0-9.\-]/', '', str_replace(['(', ')'], ['-', ''], $value));

        if (isset($map['amount'])) {
            $value = $clean($row[$map['amount']] ?? null);

            return $value === null || ! is_numeric($value) ? null : Money::round($value);
        }

        $credit = $clean(isset($map['credit']) ? ($row[$map['credit']] ?? null) : null);
        $debit = $clean(isset($map['debit']) ? ($row[$map['debit']] ?? null) : null);

        if ($credit === null && $debit === null) {
            return null;
        }

        return Money::round(Money::sub($credit ?? '0', ltrim((string) ($debit ?? '0'), '-')));
    }
}

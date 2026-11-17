<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Supplier statement as an Excel sheet.
 */
class LedgerStatementExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /**
     * @param  array{opening: string, lines: list<array<string, mixed>>, closing: string}  $statement
     */
    public function __construct(private readonly string $supplier, private readonly array $statement) {}

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        $rows = [['', 'Opening balance', '', '', '', '', '', $this->statement['opening']]];

        foreach ($this->statement['lines'] as $line) {
            $rows[] = [$line['date'], $line['type'], $line['reference'], $line['description'], $line['original'], $line['debit'], $line['credit'], $line['balance']];
        }

        $rows[] = ['', 'Closing balance', '', '', '', '', '', $this->statement['closing']];

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Date', 'Type', 'Reference', 'Description', 'Original amount', 'Owed (GBP)', 'Paid (GBP)', 'Balance (GBP)'];
    }

    public function title(): string
    {
        return mb_substr($this->supplier, 0, 31);
    }
}

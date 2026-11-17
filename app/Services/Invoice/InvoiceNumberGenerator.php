<?php

namespace App\Services\Invoice;

use App\Models\InvoiceCounter;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Invoice and draft numbers. One counter row per series, read with SELECT ... FOR UPDATE inside
 * the caller's transaction and only ever incremented, so a number is never handed out twice and a
 * deleted file's number is never reused.
 */
class InvoiceNumberGenerator
{
    /**
     * The next number of a series. Must be called inside a database transaction.
     */
    public function nextNumber(string $series): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invoice numbers must be generated inside a database transaction.');
        }

        $counter = InvoiceCounter::query()->where('name', $series)->lockForUpdate()->first();

        if ($counter === null) {
            InvoiceCounter::query()->insertOrIgnore(['name' => $series, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $counter = InvoiceCounter::query()->where('name', $series)->lockForUpdate()->firstOrFail();
        }

        $next = $counter->last_number + 1;
        $counter->forceFill(['last_number' => $next])->save();

        return $next;
    }

    /**
     * @return array{seq: int, number: string} e.g. 41 and "YFHL41"
     */
    public function nextInvoice(): array
    {
        $seq = $this->nextNumber(InvoiceCounter::BOOKING);

        return ['seq' => $seq, 'number' => Settings::string('invoice_prefix', 'YFHL').$seq];
    }

    /**
     * "DR-000001".
     */
    public function nextDraft(): string
    {
        return 'DR-'.str_pad((string) $this->nextNumber(InvoiceCounter::DRAFT), 6, '0', STR_PAD_LEFT);
    }
}

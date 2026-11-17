<?php

namespace App\Services\Reconciliation;

use App\Enums\BankLineStatus;
use App\Models\BankStatementLine;
use App\Models\BookingPayment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Matches bank statement credits with recorded customer payments. It only suggests:
 * every match is confirmed by a person, nothing matches silently.
 */
class ReconciliationMatcher
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Candidate payments for a credit line, best first, each with a score and the reasons.
     *
     * @return Collection<int, array{payment: BookingPayment, score: int, reasons: list<string>}>
     */
    public function suggest(BankStatementLine $line, int $limit = 5): Collection
    {
        if (! $line->isCredit()) {
            return collect();
        }

        $window = max(0, Settings::int('reconcile_date_window_days', 3));
        $date = Carbon::parse($line->line_date);

        return BookingPayment::query()
            ->whereNull('bank_line_id')
            ->whereDate('paid_at', '>=', $date->copy()->subDays($window)->toDateString())
            ->whereDate('paid_at', '<=', $date->copy()->addDays($window)->toDateString())
            ->with('booking')
            ->get()
            ->map(fn (BookingPayment $payment): ?array => $this->score($line, $payment))
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    /**
     * Score one payment against a credit line, or null when the amount rules it out.
     *
     * @return array{payment: BookingPayment, score: int, reasons: list<string>}|null
     */
    private function score(BankStatementLine $line, BookingPayment $payment): ?array
    {
        $tolerance = Money::div(Settings::get('reconcile_fee_tolerance_percent', '3'), '100');
        $feeMethods = config('yourflights.fee_methods', []);
        $date = Carbon::parse($line->line_date);
        $text = mb_strtolower(trim($line->description.' '.$line->reference));
        $currency = $line->account->currency ?? 'GBP';
        $expected = $currency === 'GBP' ? (string) $payment->amount_gbp : ($payment->currency === $currency ? (string) $payment->amount : null);
        if ($expected === null) {
            return null;
        }

        $reasons = [];
        $score = 0;
        $difference = Money::sub($expected, $line->amount);

        if (Money::isZero(Money::round($difference))) {
            $score += 50;
            $reasons[] = 'Same amount';
        } elseif (in_array($payment->method, $feeMethods, true) && ! Money::isNegative($difference)
            && Money::compare($difference, Money::mul($expected, $tolerance)) <= 0) {
            // Card and payment-link processors keep a fee, so the bank receives a little less.
            $score += 30;
            $reasons[] = 'Amount within the card fee ('.Money::format($difference, $currency).')';
        } else {
            return null;
        }

        $invoice = mb_strtolower((string) $payment->booking?->invoice_no);
        if ($invoice !== '' && str_contains($text, $invoice)) {
            $score += 40;
            $reasons[] = 'Invoice number in the description';
        }

        $name = mb_strtolower((string) $payment->booking?->customer_name);
        $surname = (string) last(preg_split('/\s+/', $name) ?: ['']);
        if ($name !== '' && (str_contains($text, $name) || (mb_strlen($surname) > 2 && str_contains($text, $surname)))) {
            $score += 20;
            $reasons[] = 'Customer name in the description';
        }

        $days = abs($date->diffInDays(Carbon::parse($payment->paid_at)));
        $score += max(0, 10 - (int) $days * 3);
        $reasons[] = $days < 1 ? 'Same day' : (int) $days.' day(s) apart';

        return ['payment' => $payment, 'score' => $score, 'reasons' => $reasons];
    }

    /**
     * Confirm a match between a statement line and one or more payments.
     *
     * @param  list<int>  $paymentIds
     */
    public function match(BankStatementLine $line, array $paymentIds, User $actor): BankStatementLine
    {
        $payments = BookingPayment::query()->whereIn('id', $paymentIds)->get();

        if ($payments->isEmpty()) {
            throw ValidationException::withMessages(['payments' => 'Choose at least one payment.']);
        }
        if ($payments->contains(fn (BookingPayment $p) => $p->bank_line_id !== null && $p->bank_line_id !== $line->id)) {
            throw ValidationException::withMessages(['payments' => 'One of these payments is already matched to another line.']);
        }

        return DB::transaction(function () use ($line, $payments, $actor): BankStatementLine {
            BookingPayment::query()->whereIn('id', $payments->pluck('id'))->update(['bank_line_id' => $line->id]);
            $line->update(['status' => BankLineStatus::Matched, 'matched_by' => $actor->id, 'matched_at' => now(), 'dispute_note' => null]);
            $this->audit->record('updated', $line, ['status' => 'unmatched'], ['status' => 'matched', 'payments' => $payments->pluck('id')->all()]);

            return $line;
        });
    }

    public function unmatch(BankStatementLine $line): BankStatementLine
    {
        return DB::transaction(function () use ($line): BankStatementLine {
            BookingPayment::query()->where('bank_line_id', $line->id)->update(['bank_line_id' => null]);
            $line->update(['status' => BankLineStatus::Unmatched, 'matched_by' => null, 'matched_at' => null]);

            return $line;
        });
    }

    public function dispute(BankStatementLine $line, string $note): BankStatementLine
    {
        $line->update(['status' => BankLineStatus::Disputed, 'dispute_note' => $note]);

        return $line;
    }
}

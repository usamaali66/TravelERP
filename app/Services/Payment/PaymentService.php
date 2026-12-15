<?php

namespace App\Services\Payment;

use App\Mail\PaymentReceiptMail;
use App\Mail\PaymentRequestMail;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\User;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\RateService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Customer payments. There is no payment API: the portal only records where each payment came
 * from (PayPal, Teya, Bank Transfer ...). Received and remaining are recalculated after every change.
 */
class PaymentService
{
    public function __construct(
        private readonly RateService $rates,
        private readonly CurrencyService $currency,
    ) {}

    /**
     * @param  array{amount: mixed, currency?: ?string, paid_at: mixed, method: string, source: string, reference?: ?string, note?: ?string}  $data
     */
    public function record(Booking $booking, array $data, User $receiver, bool $sendReceipt = true): BookingPayment
    {
        $payment = DB::transaction(function () use ($booking, $data, $receiver): BookingPayment {
            $payment = $booking->payments()->create([...$this->money($data), 'received_by' => $receiver->id]);
            $this->recalculate($booking);

            return $payment;
        });

        if ($sendReceipt) {
            $this->sendReceipt($payment);
        }

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BookingPayment $payment, array $data): BookingPayment
    {
        DB::transaction(function () use ($payment, $data): void {
            $payment->update($this->money($data));
            $this->recalculate($payment->booking);
        });

        return $payment;
    }

    public function delete(BookingPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $booking = $payment->booking;
            $payment->delete();
            $this->recalculate($booking);
        });
    }

    /**
     * received_total = Σ payments in GBP; remaining = sale price − received.
     */
    public function recalculate(Booking $booking): void
    {
        $received = Money::round((string) $booking->payments()->sum('amount_gbp'));

        $booking->forceFill([
            'received_total' => $received,
            'remaining' => Money::round(Money::sub($booking->sale_price, $received)),
        ])->save();
    }

    /**
     * E-mail the receipt now, so it does not depend on a queue worker on the server. A mail problem is logged and
     * reported as false; it never undoes or blocks the payment.
     */
    public function sendReceipt(BookingPayment $payment): bool
    {
        $booking = $payment->booking;

        if (blank($booking?->email)) {
            return false;
        }

        try {
            Mail::to($booking->email)->sendNow(new PaymentReceiptMail($payment->fresh(['booking'])));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Plain e-mail asking the customer to pay (pasted link or the company bank details).
     *
     * @param  array{method: string, amount: mixed, message?: ?string, link?: ?string}  $data
     */
    public function sendRequest(Booking $booking, array $data): bool
    {
        try {
            Mail::to($booking->email)->queue(new PaymentRequestMail(
                $booking,
                $data['method'],
                Money::round($data['amount']),
                $data['message'] ?? null,
                $data['link'] ?? null,
            ));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Amount, currency, the rate on the payment date and the GBP value.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function money(array $data): array
    {
        $currency = strtoupper((string) ($data['currency'] ?? 'GBP'));
        $rate = $this->rates->rate($currency, $data['paid_at'], 'currency');

        return [
            'amount' => Money::round($data['amount']),
            'currency' => $currency,
            'exchange_rate' => $rate,
            'amount_gbp' => $this->currency->toGbp($data['amount'], $rate),
            'method' => $data['method'],
            'source' => $data['source'],
            'paid_at' => $data['paid_at'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}

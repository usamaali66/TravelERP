<?php

namespace App\Services\Payment;

use App\Mail\PaymentReceiptMail;
use App\Mail\PaymentRequestMail;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\RateService;
use App\Services\Mail\CustomerMailer;
use App\Services\Mail\MailResult;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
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
        private readonly CustomerMailer $mailer,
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

        $this->alertAdmins($payment, $booking, $receiver);

        if ($sendReceipt) {
            $this->sendReceipt($payment);
        }

        return $payment;
    }

    /**
     * Tell the admins (the Creator role) that a payment was added, with a link to match it in Bank reconciliation.
     * The person who added it is not told about their own work. A problem here never undoes or blocks the payment.
     */
    private function alertAdmins(BookingPayment $payment, Booking $booking, User $receiver): void
    {
        try {
            $amount = money($payment->amount, $payment->currency);
            $customer = trim((string) $booking->customer_name);
            $message = $receiver->name.' added '.$amount.' ('.lookup_label('payment_methods', $payment->method).') to '.$booking->invoice_no
                .($customer !== '' ? ' · '.$customer : '').'. Bank reconciliation: not matched to a bank statement line yet.';

            User::query()->active()
                ->whereHas('role', fn ($query) => $query->where('slug', Role::CREATOR))
                ->whereKeyNot($receiver->id)
                ->get()
                ->each(fn (User $admin) => $admin->notify(new PortalNotification(
                    PortalNotification::PAYMENT_ADDED,
                    'Payment received · '.$amount,
                    $message,
                    route('finance.reconciliation.index').'#receipt-'.$payment->id,
                    ['payment_id' => $payment->id, 'booking_id' => $booking->id, 'booking_url' => route('sales.bookings.show', $booking->id)],
                )));
        } catch (Throwable $e) {
            report($e);
        }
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
     * reported back; it never undoes or blocks the payment.
     */
    public function sendReceipt(BookingPayment $payment): MailResult
    {
        $booking = $payment->booking;

        if (blank($booking?->email)) {
            return MailResult::failed('This booking has no e-mail address.');
        }

        return $this->mailer->send($booking->email, new PaymentReceiptMail($payment->fresh(['booking'])));
    }

    /**
     * Plain e-mail asking the customer to pay (pasted link or the company bank details).
     *
     * @param  array{method: string, amount: mixed, message?: ?string, link?: ?string}  $data
     */
    public function sendRequest(Booking $booking, array $data): MailResult
    {
        return $this->mailer->send($booking->email, new PaymentRequestMail(
            $booking,
            $data['method'],
            Money::round($data['amount']),
            $data['message'] ?? null,
            $data['link'] ?? null,
        ));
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

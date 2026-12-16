<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequestRequest;
use App\Http\Requests\SavePaymentRequest;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Currency;
use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Services\Payment\PaymentService;
use App\Support\Lookup;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Payments on a booking (allowed in any stage). The "payment" feature switches apply,
 * and the booking must be inside the user's scope.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly DocumentService $documents,
    ) {}

    public function create(int $booking): View
    {
        $model = $this->booking($booking);

        return view('sales.payments.form', $this->formData($model, new BookingPayment([
            'amount' => $model->remaining,
            'currency' => 'GBP',
            'paid_at' => company_today(),
            'method' => $model->payment_method,
            'source' => config('yourflights.method_source')[$model->payment_method] ?? null,
        ])));
    }

    public function store(SavePaymentRequest $request, int $booking): RedirectResponse
    {
        $model = $this->booking($booking);
        $payment = $this->payments->record($model, $request->safe()->except('receipt_file'), $this->user(), sendReceipt: false);
        $this->saveReceipt($payment, $request->file('receipt_file'));
        $sent = $this->payments->sendReceipt($payment);
        $receipt = match (true) {
            $sent->sent => 'Receipt sent.',
            blank($model->email) => 'No receipt: this booking has no e-mail address.',
            default => 'The receipt e-mail could not be sent; use Resend on the payment. '.$sent->reason,
        };

        $paid = ! Money::isPositive($model->fresh()->remaining);

        return redirect()->to(route('sales.bookings.show', $model->id).'#tab-payments')
            ->with('toast', ['type' => 'success', 'message' => 'Payment of '.money($payment->amount, $payment->currency).' recorded. '.$receipt])
            ->with('payment_added', $payment->id)
            ->with('fully_paid', $paid);
    }

    public function edit(int $id): View
    {
        $payment = $this->payment($id);

        return view('sales.payments.form', $this->formData($payment->booking, $payment));
    }

    public function update(SavePaymentRequest $request, int $id): RedirectResponse
    {
        $payment = $this->payment($id);
        $this->payments->update($payment, $request->safe()->except('receipt_file'));
        $this->saveReceipt($payment, $request->file('receipt_file'));

        return redirect()->to(route('sales.bookings.show', $payment->booking_id).'#tab-payments')
            ->with('toast', ['type' => 'success', 'message' => 'Payment updated']);
    }

    public function delete(int $id): View
    {
        $payment = $this->payment($id);

        return view('crud.delete', [
            'routeBase' => 'sales.payments',
            'singular' => 'Payment',
            'plural' => 'Payments',
            'titleAttribute' => 'reference',
            'record' => $payment,
            'indexUrl' => route('sales.bookings.index'),
            'cancelUrl' => route('sales.bookings.show', $payment->booking_id).'#tab-payments',
            'blocked' => $payment->isMatched() ? 'This payment is matched to a bank statement line. Unmatch it in Bank reconciliation first.' : null,
            'summary' => [
                'Booking' => $payment->booking->invoice_no,
                'Amount' => money($payment->amount, $payment->currency),
                'Date' => fmt_date($payment->paid_at),
                'Source' => Lookup::label('payment_sources', $payment->source),
            ],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $payment = $this->payment($id);

        if ($payment->isMatched()) {
            return redirect()->route('sales.payments.delete', $payment->id)
                ->with('toast', ['type' => 'error', 'message' => 'Unmatch this payment in Bank reconciliation first.']);
        }

        $bookingId = $payment->booking_id;
        $payment->documents->each(fn (Document $document) => $this->documents->delete($document));
        $this->payments->delete($payment);

        return redirect()->to(route('sales.bookings.show', $bookingId).'#tab-payments')
            ->with('toast', ['type' => 'success', 'message' => 'Payment removed']);
    }

    /**
     * The receipt file sent with the form; a new file replaces the one already on the payment.
     */
    private function saveReceipt(BookingPayment $payment, mixed $file): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $current = $payment->documents()->where('category', 'payment_receipt')->latest('id')->first();
        $current instanceof Document
            ? $this->documents->replace($current, $file)
            : $this->documents->upload($payment, $file, 'payment_receipt', $this->user());
    }

    public function request(int $booking): View
    {
        $model = $this->booking($booking);

        return view('sales.payments.request', [
            'booking' => $model,
            'methods' => Lookup::options('payment_methods'),
            'hasBankDetails' => filled(setting('bank_details_text')),
        ]);
    }

    public function requestSend(PaymentRequestRequest $request, int $booking): RedirectResponse
    {
        $model = $this->booking($booking);
        $result = $this->payments->sendRequest($model, $request->validated());

        return redirect()->to(route('sales.bookings.show', $model->id).'#tab-payments')
            ->with('toast', $result->sent
                ? ['type' => 'success', 'message' => 'Payment request e-mailed to '.$model->email]
                : ['type' => 'error', 'message' => 'The payment request could not be sent. '.$result->reason]);
    }

    public function resend(int $id): RedirectResponse
    {
        $payment = $this->payment($id, 'view');
        $result = $this->payments->sendReceipt($payment);

        return back()->with('toast', $result->sent
            ? ['type' => 'success', 'message' => 'Receipt sent again to '.$payment->booking->email]
            : ['type' => 'error', 'message' => 'The receipt could not be sent. '.$result->reason]);
    }

    public function receipt(int $id): Response
    {
        $payment = $this->payment($id, 'view');

        return Pdf::loadView('pdf.receipt', ['payment' => $payment, 'booking' => $payment->booking])
            ->download('receipt-'.$payment->booking->invoice_no.'-'.$payment->id.'.pdf');
    }

    /**
     * The booking must be in scope; the payment switch is checked by the gate.
     */
    private function booking(int $id): Booking
    {
        $booking = Booking::query()->findOrFail($id);

        if (! $booking->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $booking;
    }

    private function payment(int $id, string $switch = 'edit'): BookingPayment
    {
        $payment = BookingPayment::query()->with('booking')->findOrFail($id);

        if ($payment->booking === null || ! $payment->booking->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $payment;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Booking $booking, BookingPayment $payment): array
    {
        return [
            'booking' => $booking,
            'payment' => $payment,
            'methods' => Lookup::options('payment_methods', $payment->method),
            'sources' => Lookup::options('payment_sources', $payment->source),
            'currencies' => Currency::codes(),
            'methodSource' => config('yourflights.method_source'),
        ];
    }
}

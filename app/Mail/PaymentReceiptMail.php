<?php

namespace App\Mail;

use App\Models\BookingPayment;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent automatically whenever a payment is recorded; the agent can resend it.
 */
class PaymentReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public BookingPayment $payment) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('yourflights.mail_from.receipts'), Settings::string('company_name', 'Your Flight Hub Ltd')), subject: 'Payment received for '.$this->payment->booking->invoice_no.' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.receipt', with: ['payment' => $this->payment, 'booking' => $this->payment->booking]);
    }
}

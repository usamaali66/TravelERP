<?php

namespace App\Mail;

use App\Mail\Concerns\SendsAsCompany;
use App\Mail\Concerns\UsesCompanySender;
use App\Models\BookingPayment;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent automatically whenever a payment is recorded; the agent can resend it.
 */
class PaymentReceiptMail extends Mailable implements SendsAsCompany, ShouldQueue
{
    use Queueable, SerializesModels, UsesCompanySender;

    public function __construct(public BookingPayment $payment) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: $this->sender(config('yourflights.mail_from.receipts')), replyTo: $this->replyAddresses(config('yourflights.mail_from.receipts')), subject: 'Payment received for '.$this->payment->booking->invoice_no.' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.receipt', with: ['payment' => $this->payment, 'booking' => $this->payment->booking]);
    }

    /**
     * The printable receipt, so the customer can keep or forward it.
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => Pdf::loadView('pdf.receipt', ['payment' => $this->payment, 'booking' => $this->payment->booking])->output(),
                'receipt-'.$this->payment->booking->invoice_no.'-'.$this->payment->id.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}

<?php

namespace App\Mail;

use App\Models\Booking;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A plain e-mail payment request: no payment API is called. It carries the link the agent
 * pasted (e.g. a Teya link) or, for Bank Transfer, the company bank details from settings.
 */
class PaymentRequestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public string $method,
        public string $amount,
        public ?string $note = null,
        public ?string $link = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Payment request for '.$this->booking->invoice_no.' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-request', with: [
            'booking' => $this->booking,
            'method' => $this->method,
            'amount' => $this->amount,
            'note' => $this->note,
            'link' => $this->link,
            'bankDetails' => $this->method === 'bank_transfer' ? Settings::string('bank_details_text') : '',
        ]);
    }
}

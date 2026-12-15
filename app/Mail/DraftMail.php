<?php

namespace App\Mail;

use App\Models\BookingDraft;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DraftMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public BookingDraft $draft) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('yourflights.mail_from.drafts'), Settings::string('company_name', 'Your Flight Hub Ltd')), subject: $this->draft->type->name.' for '.$this->draft->booking->invoice_no.' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.draft', with: ['draft' => $this->draft, 'booking' => $this->draft->booking]);
    }
}

<?php

namespace App\Mail;

use App\Mail\Concerns\SendsAsCompany;
use App\Mail\Concerns\UsesCompanySender;
use App\Models\BookingDraft;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DraftMail extends Mailable implements SendsAsCompany, ShouldQueue
{
    use Queueable, SerializesModels, UsesCompanySender;

    public function __construct(public BookingDraft $draft) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: $this->sender(config('yourflights.mail_from.drafts')), replyTo: $this->replyAddresses(config('yourflights.mail_from.drafts')), subject: $this->draft->type->name.' for '.$this->draft->booking->invoice_no.' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.draft', with: ['draft' => $this->draft, 'booking' => $this->draft->booking]);
    }
}

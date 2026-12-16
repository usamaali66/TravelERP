<?php

namespace App\Mail;

use App\Mail\Concerns\SendsAsCompany;
use App\Mail\Concerns\UsesCompanySender;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Send test e-mail" on the Settings screen: same From address and route as a booking draft.
 */
class TestMail extends Mailable implements SendsAsCompany
{
    use UsesCompanySender;

    public function envelope(): Envelope
    {
        $from = (string) config('yourflights.mail_from.drafts');

        return new Envelope(from: $this->sender($from), replyTo: $this->replyAddresses($from), subject: 'Test e-mail from the portal');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>E-mail from the portal is working.</p>');
    }
}

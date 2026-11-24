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

class FlightReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public int $daysBefore) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your flight '.$this->booking->route().' is in '.$this->daysBefore.' '.str('day')->plural($this->daysBefore).' · '.Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.flight-reminder', with: ['booking' => $this->booking, 'daysBefore' => $this->daysBefore]);
    }
}

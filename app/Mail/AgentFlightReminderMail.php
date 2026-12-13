<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the agent of the file that their customer flies soon (the customer gets FlightReminderMail).
 */
class AgentFlightReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public int $daysBefore) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Flight in '.$this->daysBefore.' '.str('day')->plural($this->daysBefore).': '.$this->booking->invoice_no.' · '.$this->booking->customer_name);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.agent-flight-reminder', with: ['booking' => $this->booking, 'daysBefore' => $this->daysBefore]);
    }
}

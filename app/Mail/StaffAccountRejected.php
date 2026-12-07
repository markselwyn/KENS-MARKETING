<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StaffAccountRejected extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $staffName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Ken's Marketing staff registration decision");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.staff-account-rejected');
    }
}

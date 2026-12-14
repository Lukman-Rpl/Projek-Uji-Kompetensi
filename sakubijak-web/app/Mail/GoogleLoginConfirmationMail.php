<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GoogleLoginConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $confirmationUrl,
        public int $expiresInMinutes,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Konfirmasi login Google SakuBijak');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.google-login-confirmation',
        );
    }
}

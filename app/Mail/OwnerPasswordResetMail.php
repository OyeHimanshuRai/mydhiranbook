<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the shop owner that a MyDhiranBook administrator reset their password. Never contains the password. */
class OwnerPasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $shopName, public string $when) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your MyDhiranBook password was reset by an administrator');
    }

    public function content(): Content { return new Content(view: 'emails.owner-password-reset'); }
}

<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Письмо после регистрации: три шага до первой заявки.
 */
class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** Пауза между повторами в секундах. */
    public int $backoff = 120;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Три шага до первой заявки в '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.welcome', with: [
            'name' => MailText::plain($this->user->name),
            'appUrl' => url('/'),
        ]);
    }
}

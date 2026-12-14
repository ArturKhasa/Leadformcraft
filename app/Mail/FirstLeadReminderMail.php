<?php

namespace App\Mail;

use App\Models\Form;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Напоминание тому, кто зарегистрировался, но так и не получил ни одной заявки:
 * с формой — как её разместить, без формы — как её создать.
 */
class FirstLeadReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** Пауза между повторами в секундах. */
    public int $backoff = 120;

    public function __construct(public User $user, public ?Form $form) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->form === null
            ? 'Соберите первую лид-форму за пару минут'
            : 'Ваша форма готова — осталось её разместить');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.first-lead-reminder', with: [
            'name' => MailText::plain($this->user->name),
            'formName' => MailText::plain($this->form?->name),
            'shareUrl' => $this->form === null ? null : url("/forms/{$this->form->id}?tab=share"),
            'publicUrl' => $this->form === null ? null : route('forms.public', ['form' => $this->form->id]),
            'appUrl' => url('/'),
        ]);
    }
}

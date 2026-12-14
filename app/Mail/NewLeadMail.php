<?php

namespace App\Mail;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Письмо автору формы о новой заявке. Заявка сверх лимита тарифа приходит без ответов и зовёт на страницу тарифа.
 */
class NewLeadMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** Пауза между повторами в секундах. */
    public int $backoff = 120;

    public function __construct(public Lead $lead) {}

    public function envelope(): Envelope
    {
        $formName = $this->lead->form->name;

        return new Envelope(subject: $this->lead->isLocked()
            ? "Заявка скрыта: лимит тарифа исчерпан — «{$formName}»"
            : "Новая заявка — «{$formName}»");
    }

    public function content(): Content
    {
        $form = $this->lead->form;

        return new Content(markdown: 'mail.new-lead', with: [
            'formName' => MailText::plain($form->name),
            'isLocked' => $this->lead->isLocked(),
            'answers' => $this->lead->isLocked() ? [] : $this->answers(),
            'source' => MailText::plain($this->source()),
            'leadsUrl' => url("/forms/{$form->id}?tab=leads"),
            'settingsUrl' => url("/forms/{$form->id}"),
            'tariffUrl' => url('/tariff'),
        ]);
    }

    /**
     * Ответы заявки парами «вопрос — ответ».
     *
     * @return list<array{label: string, value: string}>
     */
    private function answers(): array
    {
        $answers = [];

        foreach ($this->lead->answers as $answer) {
            $value = isset($answer['options'])
                ? implode(', ', array_filter([...array_column($answer['options'], 'label'), $answer['freeText'] ?? '']))
                : (string) ($answer['value'] ?? '');

            if ($value !== '') {
                $answers[] = ['label' => MailText::plain($answer['label'] ?? ''), 'value' => MailText::plain($value)];
            }
        }

        return $answers;
    }

    /**
     * Откуда пришла заявка: рекламные метки, а без них — площадка.
     */
    private function source(): string
    {
        $utm = implode(' / ', array_filter([$this->lead->utm_source, $this->lead->utm_medium, $this->lead->utm_campaign]));

        return $utm !== '' ? $utm : (string) $this->lead->source;
    }
}

<?php

namespace App\Support;

use App\Enums\BlockType;
use App\Enums\LeadStatus;
use App\Enums\SocialNetwork;
use App\Enums\WebhookEvent;
use App\Models\Form;
use App\Models\Lead;
use Illuminate\Support\Str;

/**
 * Собирает тело запроса, которое уходит в CRM.
 */
final class WebhookPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function forLead(WebhookEvent $event, Lead $lead): array
    {
        $answers = $lead->answers ?? [];

        return [
            'event' => $event->value,
            'sentAt' => now()->toIso8601String(),
            'form' => self::form($lead->form),
            'lead' => [
                'id' => $lead->id,
                'status' => $lead->status->value,
                'createdAt' => $lead->created_at?->toIso8601String(),
                'completedAt' => $lead->completed_at?->toIso8601String(),
                'missedAt' => $lead->missed_at?->toIso8601String(),
                // started: false — человек открыл форму в мини-приложении и ничего не ввёл
                'started' => (bool) $lead->started,
                // Поле, на котором остановился тот, кто не отправил форму; null — заполнил всё
                'stoppedAt' => $lead->status === LeadStatus::Completed
                    ? null
                    : (new LeadProgress($lead->form->loadMissing('blocks')))->stoppedAt($answers),
                'contacts' => (object) LeadAnswers::contacts($answers),
                'answers' => self::questions($answers),
                'fields' => $answers,
                'source' => $lead->source,
                'utm' => [
                    'source' => $lead->utm_source,
                    'medium' => $lead->utm_medium,
                    'campaign' => $lead->utm_campaign,
                    'content' => $lead->utm_content,
                    'term' => $lead->utm_term,
                ],
                // Заполнено, если форма открыта в мини-приложении соцсети: network — max, telegram, vk или ok
                'social' => $lead->socialProfile(),
                // То же для MAX в прежнем виде: по chatId бот может написать человеку
                'max' => $lead->social_network !== SocialNetwork::Max ? null : [
                    'userId' => $lead->max_user_id,
                    'chatId' => $lead->max_chat_id,
                    'name' => $lead->max_name,
                    'username' => $lead->max_username,
                ],
                'referrer' => $lead->referrer,
                'pageUrl' => $lead->page_url,
                'ip' => $lead->ip,
                'userAgent' => $lead->user_agent,
                'device' => ['platform' => $lead->platform, 'os' => $lead->os, 'browser' => $lead->browser],
                'locale' => $lead->locale,
                'timezone' => $lead->timezone,
            ],
        ];
    }

    /**
     * Пример заявки для проверки приёмника: все поля формы заполнены тестовыми данными.
     *
     * @return array<string, mixed>
     */
    public static function sample(Form $form): array
    {
        $samples = [
            BlockType::InputFirstName->value => 'Иван',
            BlockType::InputLastName->value => 'Иванов',
            BlockType::InputMiddleName->value => 'Иванович',
            BlockType::InputBirthday->value => '1990-01-31',
            BlockType::InputPhone->value => '+79990000000',
            BlockType::InputEmail->value => 'ivan@example.com',
            BlockType::InputCity->value => 'Москва',
        ];

        $answers = [];

        foreach ($form->blocks as $block) {
            $answer = ['blockId' => $block->id, 'type' => $block->type->value, 'label' => $block->label()];

            if ($block->type === BlockType::ListOptions) {
                $first = $block->data['options'][0] ?? null;
                $answers[] = $answer + [
                    'options' => $first ? [['id' => $first['id'], 'label' => $first['label']]] : [],
                    'freeText' => '',
                ];
            } elseif (isset($samples[$block->type->value])) {
                $answers[] = $answer + ['value' => $samples[$block->type->value]];
            }
        }

        $lead = (new Lead)->forceFill([
            'id' => (string) Str::uuid(),
            'status' => LeadStatus::Completed,
            'answers' => $answers,
            'source' => 'test',
            'created_at' => now(),
            'completed_at' => now(),
        ]);
        $lead->setRelation('form', $form);

        return self::forLead(WebhookEvent::Test, $lead);
    }

    /**
     * @return array{id: string, name: string, title: string|null, owner: array{name: string, email: string}|null}
     */
    private static function form(Form $form): array
    {
        return [
            'id' => $form->id,
            'name' => $form->name,
            'title' => $form->title,
            // Автор формы: в общей интеграции пространства по нему видно, чья заявка
            'owner' => $form->user === null ? null : ['name' => $form->user->name, 'email' => $form->user->email],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return list<array<string, mixed>>
     */
    private static function questions(array $answers): array
    {
        $questions = [];

        foreach ($answers as $answer) {
            if (($answer['type'] ?? null) !== BlockType::ListOptions->value) {
                continue;
            }

            $questions[] = [
                'blockId' => $answer['blockId'],
                'question' => $answer['label'],
                'options' => array_column($answer['options'] ?? [], 'label'),
                'freeText' => $answer['freeText'] ?? '',
            ];
        }

        return $questions;
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\LeadStatus;
use App\Enums\SocialNetwork;
use App\Models\Lead;
use App\Support\LeadProgress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Lead
 */
class LeadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            // Заявка сверх лимита тарифа: контакты и ответы скрыты, пока пространство не повысит тариф
            'isLocked' => $this->isLocked(),
            'name' => $this->isLocked() ? null : $this->name,
            'phone' => $this->isLocked() ? null : $this->phone,
            'email' => $this->isLocked() ? null : $this->email,
            'answers' => $this->isLocked() ? [] : $this->answers,
            // false — человек открыл форму в мини-приложении и ничего не ввёл
            'started' => $this->started,
            // На каком поле остановился тот, кто не отправил форму; null — заполнил всё, но не нажал кнопку
            'stoppedAt' => $this->status !== LeadStatus::Completed && $this->relationLoaded('form')
                ? (new LeadProgress($this->form))->stoppedAt($this->answers ?? [])
                : null,
            'source' => $this->source,
            'utm' => [
                'source' => $this->utm_source,
                'medium' => $this->utm_medium,
                'campaign' => $this->utm_campaign,
                'content' => $this->utm_content,
                'term' => $this->utm_term,
            ],
            'social' => $this->isLocked() ? null : $this->socialProfile(),
            'max' => $this->social_network !== SocialNetwork::Max || $this->isLocked() ? null : [
                'userId' => $this->max_user_id,
                'chatId' => $this->max_chat_id,
                'name' => $this->max_name,
                'username' => $this->max_username,
            ],
            'referrer' => $this->referrer,
            'pageUrl' => $this->page_url,
            'ip' => $this->isLocked() ? null : $this->ip,
            'platform' => $this->platform,
            'os' => $this->os,
            'browser' => $this->browser,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'createdAt' => $this->created_at,
            'completedAt' => $this->completed_at,
            'missedAt' => $this->missed_at,
        ];
    }
}

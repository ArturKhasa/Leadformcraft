<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\SocialNetwork;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'status', 'visitor_id', 'name', 'phone', 'email', 'answers', 'source', 'utm_source', 'utm_medium', 'utm_campaign',
    'utm_content', 'utm_term', 'referrer', 'page_url', 'ip', 'user_agent', 'platform', 'os', 'browser', 'locale',
    'timezone', 'completed_at', 'missed_at', 'social_network', 'max_bot_id', 'max_user_id', 'max_chat_id', 'max_name', 'max_username', 'started',
])]
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'answers' => '[]',
        'started' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'answers' => 'array',
            'started' => 'boolean',
            'social_network' => SocialNetwork::class,
            'max_user_id' => 'integer',
            'max_chat_id' => 'integer',
            'completed_at' => 'datetime',
            'missed_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * Профиль человека в соцсети, из мини-приложения которой открыта форма.
     * Колонки max_* названы по первой подключённой соцсети и хранят профиль в любой из них.
     *
     * @return array{network: string, userId: int, chatId: int|null, name: string|null, username: string|null, profileUrl: string|null}|null
     */
    public function socialProfile(): ?array
    {
        if ($this->social_network === null || $this->max_user_id === null) {
            return null;
        }

        return [
            'network' => $this->social_network->value,
            'userId' => $this->max_user_id,
            'chatId' => $this->max_chat_id,
            'name' => $this->max_name,
            'username' => $this->max_username,
            'profileUrl' => $this->social_network->profileUrl($this->max_user_id, $this->max_username),
        ];
    }

    /**
     * Заявка пришла сверх лимита тарифа: контакты скрыты и в CRM она не ушла.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}

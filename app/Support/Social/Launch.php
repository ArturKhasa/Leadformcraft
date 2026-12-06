<?php

namespace App\Support\Social;

use App\Enums\SocialNetwork;
use App\Models\MaxBot;

/**
 * Проверенный запуск формы в мини-приложении соцсети: кто открыл форму и где.
 */
final readonly class Launch
{
    public function __construct(
        public SocialNetwork $network,
        public int $userId,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $username = null,
        public ?int $chatId = null,
        public ?MaxBot $bot = null,
    ) {}

    public function fullName(): ?string
    {
        return trim("{$this->firstName} {$this->lastName}") ?: null;
    }

    /** Идентификатор посетителя: один и тот же на любом устройстве человека. */
    public function visitorId(): string
    {
        return "{$this->network->visitorPrefix()}_{$this->userId}";
    }

    /**
     * Колонки заявки с профилем человека в соцсети.
     *
     * @return array<string, mixed>
     */
    public function leadAttributes(): array
    {
        return [
            'social_network' => $this->network->value,
            'max_bot_id' => $this->bot?->id,
            'max_user_id' => $this->userId,
            'max_chat_id' => $this->chatId,
            'max_name' => $this->fullName(),
            'max_username' => $this->username,
        ];
    }
}

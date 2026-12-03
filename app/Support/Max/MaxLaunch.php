<?php

namespace App\Support\Max;

/**
 * Проверенные данные запуска мини-приложения MAX: кто открыл форму и из какого чата.
 */
final readonly class MaxLaunch
{
    public function __construct(
        public int $userId,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $username = null,
        public ?int $chatId = null,
        public ?string $startParam = null,
    ) {}

    public function fullName(): ?string
    {
        return trim("{$this->firstName} {$this->lastName}") ?: null;
    }

    /** Идентификатор посетителя: один и тот же на любом устройстве пользователя MAX. */
    public function visitorId(): string
    {
        return "max_{$this->userId}";
    }
}

<?php

namespace App\Enums;

/**
 * Соцсеть или мессенджер, в мини-приложении которого открывается форма.
 */
enum SocialNetwork: string
{
    case Max = 'max';
    case Telegram = 'telegram';
    case Vk = 'vk';
    case Ok = 'ok';

    public function label(): string
    {
        return match ($this) {
            self::Max => 'MAX',
            self::Telegram => 'Telegram',
            self::Vk => 'ВКонтакте',
            self::Ok => 'Одноклассники',
        };
    }

    /**
     * Начало id посетителя, которого узнали по аккаунту соцсети: max_123, tg_123, vk_123, ok_123.
     */
    public function visitorPrefix(): string
    {
        return $this === self::Telegram ? 'tg' : $this->value;
    }

    /**
     * Мессенджеры, где форма открывается в мини-приложении чат-бота.
     */
    public function hasBots(): bool
    {
        return $this === self::Max || $this === self::Telegram;
    }

    /**
     * Ссылка на профиль человека; в мессенджерах она есть только у тех, кто задал ник.
     */
    public function profileUrl(int $userId, ?string $username): ?string
    {
        return match ($this) {
            self::Vk => "https://vk.com/id{$userId}",
            self::Ok => "https://ok.ru/profile/{$userId}",
            self::Telegram => $username === null ? null : "https://t.me/{$username}",
            self::Max => $username === null ? null : "https://max.ru/{$username}",
        };
    }

    /**
     * Регулярное выражение для id посетителя, который браузеру присваивать нельзя.
     */
    public static function reservedVisitorPattern(): string
    {
        return '/^(?:'.implode('|', array_map(fn (self $network): string => $network->visitorPrefix(), self::cases())).')_/i';
    }
}

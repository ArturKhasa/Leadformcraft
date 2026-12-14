<?php

namespace App\Support\SupportDesk;

/**
 * Сообщение, пришедшее боту поддержки, в одинаковом для MAX и Telegram виде.
 */
final readonly class IncomingMessage
{
    /**
     * @param  bool  $isDialog  личный диалог человека с ботом, а не группа
     * @param  string  $messageId  пустой, когда человек только запустил бота и сообщения ещё нет
     * @param  string|null  $startPayload  параметр запуска бота: null — это не запуск, пустая строка — запуск без параметра
     */
    public function __construct(
        public int $chatId,
        public bool $isDialog,
        public int $senderId,
        public string $senderName,
        public ?string $senderUsername,
        public string $messageId,
        public string $text,
        public bool $hasAttachments,
        public ?string $replyToMessageId,
        public ?string $startPayload,
    ) {}

    /**
     * Параметр команды /start в тексте сообщения; null — это не команда запуска.
     */
    public static function startPayloadIn(string $text): ?string
    {
        return preg_match('/^\/start(?:@\w+)?(?:\s+(\S+))?\s*$/u', $text, $matches) === 1 ? ($matches[1] ?? '') : null;
    }

    /**
     * Код из команды /operators, которой оператор привязывает чат; null — это не она.
     */
    public function operatorsCode(): ?string
    {
        return preg_match('/^\/operators(?:@\w+)?\s+(\S+)\s*$/u', $this->text, $matches) === 1 ? $matches[1] : null;
    }
}

<?php

namespace App\Mail;

/**
 * Текст, который ввёл пользователь или посетитель формы, для писем в разметке Markdown.
 */
final class MailText
{
    /**
     * Делает строку обычным текстом: без этого посетитель формы мог бы вставить в письмо владельцу ссылку или заголовок.
     * Угловые скобки не трогает — их экранирует Blade.
     */
    public static function plain(?string $text): string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~=:])/', '\\\\$1', $singleLine);
    }
}

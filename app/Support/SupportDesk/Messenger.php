<?php

namespace App\Support\SupportDesk;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Что бот поддержки умеет в своём мессенджере: принимать сообщения и отправлять их.
 * MAX присылает сообщения на наш адрес (вебхук), у Telegram мы забираем их сами.
 *
 * Отказ мессенджера (чат недоступен, человек остановил бота) методы возвращают значением,
 * а сбой связи или ошибку сервера бросают исключением: тогда мессенджер пришлёт сообщение ещё раз.
 */
interface Messenger
{
    /** Заголовок, в котором мессенджер присылает секрет вебхука. */
    public function secretHeader(): string;

    /**
     * Готовит бота к приёму сообщений: MAX начинает присылать их на наш адрес, Telegram — отдавать по запросу.
     *
     * @throws ConnectionException|RequestException
     */
    public function subscribe(string $token, string $url, string $secret): bool;

    /**
     * Отменяет доставку сообщений на наш адрес, если она была включена.
     *
     * @throws ConnectionException|RequestException
     */
    public function unsubscribe(string $token, string $url): bool;

    /**
     * Разбирает уведомление мессенджера; null — в нём нет сообщения от человека.
     *
     * @param  array<string, mixed>  $update
     */
    public function parse(array $update): ?IncomingMessage;

    /**
     * Отправляет текст в чат и возвращает id сообщения или null, если мессенджер отказал.
     *
     * @throws ConnectionException|RequestException
     */
    public function send(string $token, int $chatId, string $text): ?string;

    /**
     * Передаёт сообщение в другой чат вместе с вложениями; с подписью — строками о том, от кого оно.
     *
     * @return list<string> id отправленных сообщений; пустой список — мессенджер отказал
     *
     * @throws ConnectionException|RequestException
     */
    public function relay(string $token, int $chatId, IncomingMessage $message, ?string $header = null): array;
}

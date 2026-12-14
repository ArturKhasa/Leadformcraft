<?php

namespace App\Http\Controllers;

use App\Models\SupportChannel;
use App\Support\SupportDesk\SupportDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportWebhookController extends Controller
{
    /**
     * Сообщение боту поддержки от MAX или Telegram. Подлинность подтверждает секрет, заданный при подключении бота.
     * Сбой отправки отдаёт 500, и мессенджер повторит уведомление позже.
     */
    public function __invoke(Request $request, SupportChannel $channel, SupportDesk $desk): JsonResponse
    {
        $messenger = $desk->messenger($channel->bot);

        abort_unless(hash_equals($channel->webhook_secret, (string) $request->header($messenger->secretHeader())), 403);

        $message = $messenger->parse($request->json()->all());

        if ($message !== null) {
            $desk->handle($channel, $message);
        }

        return response()->json(['ok' => true]);
    }
}

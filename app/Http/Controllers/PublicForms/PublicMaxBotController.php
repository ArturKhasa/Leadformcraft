<?php

namespace App\Http\Controllers\PublicForms;

use App\Enums\SocialNetwork;
use App\Http\Controllers\Controller;
use App\Models\MaxBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicMaxBotController extends Controller
{
    /**
     * Какая форма открывается по кнопке мини-приложения, когда в ссылке нет конкретной формы.
     */
    public function __invoke(Request $request): JsonResponse
    {
        // Прежний адрес /public/max-bots/<ник> мессенджер не называет: это MAX.
        $form = MaxBot::query()
            ->where('platform', $request->route('platform', SocialNetwork::Max->value))
            ->where('username', $request->route('username'))
            ->firstOrFail()
            ->defaultForm;

        abort_unless($form !== null && $form->isActive(), 404);

        return response()->json(['defaultFormId' => $form->id]);
    }
}

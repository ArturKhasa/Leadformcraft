<?php

namespace App\Http\Controllers\PublicForms;

use App\Http\Controllers\Controller;
use App\Models\MaxBot;
use Illuminate\Http\JsonResponse;

class PublicMaxBotController extends Controller
{
    /**
     * Какая форма открывается по кнопке мини-приложения, когда в ссылке нет конкретной формы.
     */
    public function __invoke(MaxBot $maxBot): JsonResponse
    {
        $form = $maxBot->defaultForm;

        abort_unless($form !== null && $form->isActive(), 404);

        return response()->json(['defaultFormId' => $form->id]);
    }
}

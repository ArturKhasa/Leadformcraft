<?php

namespace App\Http\Controllers;

use App\Http\Resources\FormResource;
use App\Models\Form;
use App\Models\User;
use App\Support\Ai\AiCloneQuota;
use App\Support\Ai\AiFormCloner;
use App\Support\Ai\OpenAi;
use App\Support\Tariffs\Tariffs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * «Клонировать с ИИ»: копия формы, в которую нейросеть вносит правки по просьбе пользователя.
 */
class AiFormCloneController extends Controller
{
    public function __construct(private readonly OpenAi $openAi, private readonly AiCloneQuota $quota) {}

    /**
     * Доступно ли клонирование с ИИ и сколько попыток осталось на сегодня.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->quotaOf($request->user()));
    }

    public function store(Request $request, Form $form, AiFormCloner $cloner, Tariffs $tariffs): JsonResponse
    {
        $data = $request->validate(['prompt' => ['required', 'string', 'min:3', 'max:1000']]);
        $user = $request->user();

        abort_unless($this->openAi->isEnabled(), 503, 'Клонирование с ИИ сейчас недоступно.');

        if (! $tariffs->canActivateForm($user->workspace)) {
            throw ValidationException::withMessages(['plan' => $tariffs->formLimitMessage($user->workspace)]);
        }

        if (! $this->quota->reserve($user)) {
            throw ValidationException::withMessages([
                'prompt' => 'На сегодня клонирования с ИИ закончились: доступно '.$this->quota->limit().' в сутки. Попробуйте завтра.',
            ]);
        }

        try {
            $result = $cloner->clone($form, $user, $data['prompt']);
        } catch (Throwable $exception) {
            // Попытка не тратится, если копия не получилась.
            $this->quota->release($user);
            report($exception);

            return response()->json(['message' => 'Нейросеть не ответила. Попытка не потрачена — попробуйте ещё раз.'], 502);
        }

        $copy = $result['form']->load(['blocks', 'user'])->loadCount(['views', 'completedLeads']);

        return (new FormResource($copy))
            ->additional(['report' => $result['report'], 'quota' => $this->quotaOf($user)])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * @return array{enabled: bool, limit: int, remaining: int}
     */
    private function quotaOf(User $user): array
    {
        return [
            'enabled' => $this->openAi->isEnabled(),
            'limit' => $this->quota->limit(),
            'remaining' => $this->quota->remaining($user),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\FormStatus;
use App\Http\Resources\MaxBotResource;
use App\Models\Form;
use App\Models\MaxBot;
use App\Support\Max\MaxBotApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MaxBotController extends Controller
{
    /**
     * Боты, доступные пространству: свои и общий бот сервиса. Пользоваться могут все участники,
     * настраивать — админы пространства, которое подключило бота.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $bots = MaxBot::query()
            ->availableTo($user->workspace_id)
            // Сначала боты своего пространства, затем общий
            ->orderByRaw('CASE WHEN workspace_id = ? THEN 0 ELSE 1 END', [$user->workspace_id])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return MaxBotResource::collection($bots)->additional([
            'canManage' => $user->isAdmin(),
            // Активные формы пространства — для выбора формы по умолчанию (её задаёт админ)
            'forms' => $user->isAdmin()
                ? $user->workspace->forms()
                    ->where('status', FormStatus::Active->value)
                    ->orderBy('name')
                    ->orderBy('id')
                    ->get(['id', 'name'])
                    ->map(fn (Form $form): array => ['id' => $form->id, 'name' => $form->name])
                : [],
        ]);
    }

    /**
     * Подключает бота к пространству по токену доступа; повторное подключение обновляет токен.
     */
    public function store(Request $request, MaxBotApi $api): MaxBotResource
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:512']])['token'];

        try {
            $info = $api->bot(trim($token));
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages(['token' => 'MAX сейчас не отвечает. Попробуйте ещё раз через минуту.']);
        }

        if ($info === null) {
            throw ValidationException::withMessages(['token' => 'MAX не принял этот токен. Скопируйте «Токен доступа» из настроек бота ещё раз.']);
        }

        $bot = MaxBot::query()->where('max_user_id', $info['id'])->orWhere('username', $info['username'])->first();

        if ($bot !== null && $bot->workspace_id !== $request->user()->workspace_id) {
            throw ValidationException::withMessages(['token' => 'Этот бот уже подключён к другому пространству.']);
        }

        $bot ??= $request->user()->maxBots()->make();
        $bot->fill(['max_user_id' => $info['id'], 'username' => $info['username'], 'name' => $info['name'], 'token' => trim($token)])->save();

        return new MaxBotResource($bot);
    }

    public function update(Request $request, MaxBot $maxBot): MaxBotResource
    {
        $data = $request->validate([
            'defaultFormId' => ['present', 'nullable', 'uuid', Rule::exists('forms', 'id')->where('workspace_id', $maxBot->workspace_id)],
        ]);

        $maxBot->update(['default_form_id' => $data['defaultFormId']]);

        return new MaxBotResource($maxBot);
    }

    public function destroy(MaxBot $maxBot): JsonResponse
    {
        $maxBot->delete();

        return response()->json(status: 204);
    }
}

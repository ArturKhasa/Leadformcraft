<?php

namespace App\Http\Controllers;

use App\Enums\FormStatus;
use App\Enums\SocialNetwork;
use App\Http\Resources\MaxBotResource;
use App\Models\Form;
use App\Models\MaxBot;
use App\Support\Max\MaxBotApi;
use App\Support\Social\TelegramBotApi;
use Illuminate\Database\Eloquent\Builder;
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
            // Мини-приложение VK сервиса: оно же открывается в Одноклассниках под своим id
            'vk' => [
                'appId' => filled(config('services.vk.secret')) ? config('services.vk.app_id') : null,
                'okAppId' => filled(config('services.vk.secret')) ? config('services.vk.ok_app_id') : null,
            ],
        ]);
    }

    /**
     * Подключает бота к пространству по токену доступа; повторное подключение обновляет токен.
     */
    public function store(Request $request, MaxBotApi $max, TelegramBotApi $telegram): MaxBotResource
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', Rule::in([SocialNetwork::Max->value, SocialNetwork::Telegram->value])],
            // Ник бота Telegram: нужен, только когда сервер не может спросить его у самого Telegram
            'username' => ['nullable', 'string', 'regex:/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/'],
        ]);
        $token = trim($data['token']);
        $platform = SocialNetwork::from($data['platform'] ?? SocialNetwork::Max->value);

        try {
            $info = $platform === SocialNetwork::Telegram ? $telegram->bot($token) : $max->bot($token);
        } catch (ConnectionException|RequestException) {
            if ($platform !== SocialNetwork::Telegram) {
                throw ValidationException::withMessages(['token' => 'MAX сейчас не отвечает. Попробуйте ещё раз через минуту.']);
            }

            $info = $this->telegramBotWithoutApi($token, $data['username'] ?? null);
        }

        if ($info === null) {
            throw ValidationException::withMessages(['token' => $platform === SocialNetwork::Telegram
                ? 'Telegram не принял этот токен. Скопируйте токен бота из @BotFather ещё раз.'
                : 'MAX не принял этот токен. Скопируйте «Токен доступа» из настроек бота ещё раз.']);
        }

        $bot = MaxBot::query()
            ->where('platform', $platform)
            ->where(fn (Builder $query) => $query->where('max_user_id', $info['id'])->orWhere('username', $info['username']))
            ->first();

        if ($bot !== null && $bot->workspace_id !== $request->user()->workspace_id) {
            throw ValidationException::withMessages(['token' => 'Этот бот уже подключён к другому пространству.']);
        }

        $bot ??= $request->user()->maxBots()->make();
        $bot->fill(['platform' => $platform, 'max_user_id' => $info['id'], 'username' => $info['username'], 'name' => $info['name'], 'token' => $token])->save();

        return new MaxBotResource($bot);
    }

    /**
     * Сервер не всегда может связаться с Telegram. Тогда бот подключается со слов админа: id берётся из токена,
     * ник админ называет сам. Неверный токен вреда не причинит — данные запуска из Telegram с ним просто не сойдутся.
     *
     * @return array{id: int, username: string, name: string}
     */
    private function telegramBotWithoutApi(string $token, ?string $username): array
    {
        if (! preg_match('/^(\d{3,20}):[A-Za-z0-9_-]{20,100}$/', $token, $matches)) {
            throw ValidationException::withMessages(['token' => 'Это не похоже на токен бота. Скопируйте его из @BotFather ещё раз.']);
        }

        if ($username === null) {
            throw ValidationException::withMessages([
                'username' => 'Наш сервер сейчас не может связаться с Telegram и узнать бота по токену. Укажите ник бота — подключим по нему.',
            ]);
        }

        $username = ltrim($username, '@');

        return ['id' => (int) $matches[1], 'username' => $username, 'name' => $username];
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

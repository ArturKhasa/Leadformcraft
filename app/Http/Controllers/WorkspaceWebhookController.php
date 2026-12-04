<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkspaceWebhookResource;
use App\Models\WorkspaceWebhook;
use App\Rules\PublicUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * Интеграции пространства. Доступно только админам (см. маршруты).
 */
class WorkspaceWebhookController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return WorkspaceWebhookResource::collection(
            $request->user()->workspace->webhooks()->withCount('forms')->orderBy('name')->orderBy('id')->get(),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $webhook = $request->user()->workspace->webhooks()->create($this->validated($request));

        return (new WorkspaceWebhookResource($webhook->loadCount('forms')))->response()->setStatusCode(201);
    }

    public function update(Request $request, WorkspaceWebhook $webhook): WorkspaceWebhookResource
    {
        $this->ensureOwn($request, $webhook);

        $webhook->fill($this->validated($request));

        if ($request->boolean('regenerateSecret')) {
            $webhook->secret = Str::random(40);
        }

        $webhook->save();

        return new WorkspaceWebhookResource($webhook->loadCount('forms'));
    }

    /**
     * Формы, выбравшие интеграцию, после удаления перестают отправлять заявки (связь обнуляется в базе).
     */
    public function destroy(Request $request, WorkspaceWebhook $webhook): JsonResponse
    {
        $this->ensureOwn($request, $webhook);

        $webhook->delete();

        return response()->json(status: 204);
    }

    /**
     * @return array{name: string, url: string}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2048', new PublicUrl],
            'regenerateSecret' => ['sometimes', 'boolean'],
        ]);

        return ['name' => trim($data['name']), 'url' => $data['url']];
    }

    private function ensureOwn(Request $request, WorkspaceWebhook $webhook): void
    {
        abort_unless($webhook->workspace_id === $request->user()->workspace_id, 404);
    }
}

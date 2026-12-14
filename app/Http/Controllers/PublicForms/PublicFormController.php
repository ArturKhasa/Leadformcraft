<?php

namespace App\Http\Controllers\PublicForms;

use App\Enums\LeadStatus;
use App\Enums\ProductEventName;
use App\Enums\SocialNetwork;
use App\Enums\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicLeadRequest;
use App\Http\Resources\PublicFormResource;
use App\Mail\NewLeadMail;
use App\Models\Form;
use App\Models\Lead;
use App\Support\ProductEvents;
use App\Support\Social\Launch;
use App\Support\Social\LaunchResolver;
use App\Support\Tariffs\Tariffs;
use App\Support\UserAgent;
use App\Support\WebhookDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PublicFormController extends Controller
{
    public function show(Request $request, Form $form, LaunchResolver $launches): PublicFormResource
    {
        abort_unless($form->isActive(), 404);

        $launch = $launches->resolve($request, $form);
        $visitor = $launch?->visitorId() ?? $this->validateVisitor($request);

        return (new PublicFormResource($form->load('blocks')))->additional([
            'alreadySubmitted' => $form->submit_once && $visitor !== null && $this->hasSubmitted($form, $visitor),
            // Имя из профиля соцсети и телефон из прошлой заявки: подставляются в поля формы, пока посетитель ничего не ввёл
            'prefill' => $launch === null ? null : [
                'firstName' => $launch->firstName,
                'lastName' => $launch->lastName,
                'phone' => $this->knownPhone($form, $launch),
            ],
        ]);
    }

    /**
     * Телефон, который этот пользователь соцсети уже оставлял в формах того же пространства.
     * Чужим пространствам (в том числе через общий бот) номер не раскрывается.
     */
    private function knownPhone(Form $form, Launch $launch): ?string
    {
        if ($form->workspace_id === null) {
            return null;
        }

        return Lead::query()
            ->where('social_network', $launch->network->value)
            ->where('max_user_id', $launch->userId)
            ->whereNotNull('phone')
            ->whereIn('form_id', Form::query()->select('id')->where('workspace_id', $form->workspace_id))
            ->latest('updated_at')
            ->orderBy('id')
            ->value('phone');
    }

    public function view(Request $request, Form $form, LaunchResolver $launches): JsonResponse
    {
        abort_unless($form->isActive(), 404);

        $launch = $launches->resolve($request, $form);

        $form->views()->create(['visitor_id' => $launch?->visitorId() ?? $this->validateVisitor($request), 'created_at' => now()]);

        // В мини-приложении известно, кто открыл форму: запоминаем его сразу, чтобы не потерять, если он ничего не введёт.
        if ($launch !== null && ! $form->leads()->where('visitor_id', $launch->visitorId())->exists()) {
            $form->leads()->create([
                'status' => LeadStatus::Draft,
                'started' => false,
                'visitor_id' => $launch->visitorId(),
                ...$launch->leadAttributes(),
                'source' => $launch->network->value,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000) ?: null,
                ...UserAgent::parse($request->userAgent()),
            ]);
        }

        return response()->json(status: 204);
    }

    /**
     * Сохраняет незавершённые ответы, чтобы заявку можно было отметить упущенной.
     */
    public function draft(PublicLeadRequest $request, Form $form): JsonResponse
    {
        $attributes = $request->leadAttributes();

        if ($form->submit_once && $this->hasSubmitted($form, $attributes['visitor_id'])) {
            return response()->json(status: 204);
        }

        $draft = $this->findDraft($form, $attributes['visitor_id']);

        // Пустой черновик не создаём и не помечаем начатым того, кто только открыл форму в MAX.
        if ($attributes['answers'] === [] && ($draft === null || ! $draft->started)) {
            return response()->json(status: 204);
        }

        ($draft ?? $form->leads()->make())->fill([...$attributes, 'status' => LeadStatus::Draft, 'missed_at' => null])->save();

        return response()->json(status: 204);
    }

    public function submit(PublicLeadRequest $request, Form $form, WebhookDispatcher $webhooks, Tariffs $tariffs, ProductEvents $events): JsonResponse
    {
        $attributes = $request->leadAttributes();

        $lead = DB::transaction(function () use ($form, $attributes, $tariffs): ?Lead {
            Form::whereKey($form->id)->lockForUpdate()->first();

            if ($form->submit_once && $this->hasSubmitted($form, $attributes['visitor_id'], $attributes['phone'], $attributes['email'])) {
                return null;
            }

            $lead = $this->findDraft($form, $attributes['visitor_id']) ?? $form->leads()->make();
            $lead->fill([...$attributes, 'status' => LeadStatus::Completed, 'completed_at' => now(), 'missed_at' => null]);
            // Заявка сверх лимита тарифа не теряется: она скрыта и не уходит в CRM, пока пространство не повысит тариф.
            $lead->locked_at = $form->workspace !== null && $tariffs->leadsLeft($form->workspace) === 0 ? now() : null;
            $lead->save();

            return $lead;
        });

        if ($lead === null) {
            return response()->json(['message' => 'Вы уже отправили эту форму.'], 409);
        }

        $lead->setRelation('form', $form);

        if (! $lead->isLocked()) {
            $webhooks->dispatch($lead, WebhookEvent::LeadCompleted);
        }

        if ($form->user !== null && $this->isFirstLeadOfWorkspace($form)) {
            $events->record($form->user, ProductEventName::FirstLead, $form);
        }

        // Автор узнаёт о заявке сразу, а не при следующем входе; о скрытой — тоже, чтобы знал, что лимит исчерпан.
        if ($form->notify_on_lead && $form->user !== null) {
            Mail::to($form->user)->send(new NewLeadMail($lead));
        }

        return response()->json(['id' => $lead->id], 201);
    }

    /**
     * Только что принятая заявка — первая отправленная в пространстве формы.
     */
    private function isFirstLeadOfWorkspace(Form $form): bool
    {
        return Lead::query()
            ->where('status', LeadStatus::Completed)
            ->whereIn('form_id', Form::query()->select('id')->where('workspace_id', $form->workspace_id))
            ->limit(2)
            ->count() === 1;
    }

    private function validateVisitor(Request $request): ?string
    {
        return $request->validate([
            // Префиксы max_, tg_, vk_, ok_ зарезервированы за проверенными пользователями соцсетей
            'visitorId' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'not_regex:'.SocialNetwork::reservedVisitorPattern()],
        ])['visitorId'] ?? null;
    }

    private function findDraft(Form $form, string $visitorId): ?Lead
    {
        // Незавершённая заявка посетителя; тот, кто раньше только открыл форму и вернулся, продолжает ту же запись.
        return $form->leads()
            ->where(fn (Builder $query) => $query
                ->where('status', LeadStatus::Draft)
                ->orWhere(fn (Builder $query) => $query->where('status', LeadStatus::Missed)->where('started', false)))
            ->where('visitor_id', $visitorId)
            ->latest()
            ->orderBy('id')
            ->first();
    }

    private function hasSubmitted(Form $form, string $visitorId, ?string $phone = null, ?string $email = null): bool
    {
        return $form->completedLeads()
            ->where(function (Builder $query) use ($visitorId, $phone, $email): void {
                $query->where('visitor_id', $visitorId)
                    ->when($phone, fn (Builder $query) => $query->orWhere('phone', $phone))
                    ->when($email, fn (Builder $query) => $query->orWhere('email', $email));
            })
            ->exists();
    }
}

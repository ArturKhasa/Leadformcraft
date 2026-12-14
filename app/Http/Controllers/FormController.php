<?php

namespace App\Http\Controllers;

use App\Enums\BlockType;
use App\Enums\FormStatus;
use App\Enums\ProductEventName;
use App\Http\Requests\UpdateFormRequest;
use App\Http\Resources\FormResource;
use App\Models\Form;
use App\Support\ProductEvents;
use App\Support\Tariffs\Tariffs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormController extends Controller
{
    private const array DEFAULT_BLOCKS = [BlockType::InputFirstName, BlockType::InputPhone];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(FormStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['created', 'updated', 'name'])],
            // Админ по умолчанию видит формы всего пространства; mine — только свои
            'owner' => ['nullable', Rule::in(['all', 'mine'])],
        ]);

        $forms = $this->visibleForms($request, $filters['owner'] ?? 'all')
            ->where('status', $filters['status'] ?? FormStatus::Active->value)
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(addcslashes($search, '%_\\')).'%']);
            })
            ->with('user')
            ->withCount(['views', 'completedLeads']);

        match ($filters['sort'] ?? 'created') {
            'name' => $forms->orderBy('name')->orderBy('id'),
            'updated' => $forms->orderByDesc('updated_at')->orderBy('id'),
            default => $forms->orderByDesc('created_at')->orderBy('id'),
        };

        $totals = $this->visibleForms($request, $filters['owner'] ?? 'all')->toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return FormResource::collection($forms->paginate(12))->additional([
            'totals' => [
                'active' => (int) ($totals[FormStatus::Active->value] ?? 0),
                'archive' => (int) ($totals[FormStatus::Archive->value] ?? 0),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureFormFits($request);

        $form = DB::transaction(function () use ($request): Form {
            $form = $request->user()->forms()->create(['name' => 'Лид-форма '.now()->toDateString()]);

            foreach (self::DEFAULT_BLOCKS as $position => $type) {
                $form->blocks()->create(['type' => $type, 'position' => $position + 1, 'data' => $type->defaultData()]);
            }

            return $form;
        });

        app(ProductEvents::class)->record($request->user(), ProductEventName::FormCreated, $form);

        return $this->resource($form)->response()->setStatusCode(201);
    }

    public function show(Form $form): FormResource
    {
        return $this->resource($form);
    }

    /**
     * Копия формы: оформление, поля, настройки и webhook переносятся, заявки и статистика — нет.
     * Копия принадлежит тому, кто её сделал (админ может скопировать форму участника себе).
     */
    public function duplicate(Request $request, Form $form): JsonResponse
    {
        $this->ensureFormFits($request);

        $copy = DB::transaction(function () use ($request, $form): Form {
            $copy = $form->replicate();
            $copy->forceFill([
                'name' => Str::limit($form->name, 245, '…').' (копия)',
                'status' => FormStatus::Active,
                'user_id' => $request->user()->id,
                'workspace_id' => $request->user()->workspace_id,
            ])->save();

            foreach ($form->blocks as $block) {
                $copy->blocks()->create(['type' => $block->type, 'position' => $block->position, 'data' => $block->data]);
            }

            return $copy;
        });

        return $this->resource($copy)->response()->setStatusCode(201);
    }

    public function update(UpdateFormRequest $request, Form $form): FormResource
    {
        $columns = $request->columns();

        if (($columns['status'] ?? null) === FormStatus::Active->value && ! $form->isActive()) {
            $this->ensureFormFits($request);
        }

        $form->update($columns);

        return $this->resource($form);
    }

    public function destroy(Form $form): JsonResponse
    {
        $form->delete();

        return response()->json(status: 204);
    }

    /**
     * Формы, которые пользователь видит в списке: админ — все формы пространства, участник — только свои.
     *
     * @return Builder<Form>
     */
    private function visibleForms(Request $request, string $owner): Builder
    {
        $user = $request->user();

        return Form::query()
            ->where('workspace_id', $user->workspace_id)
            ->unless($user->isAdmin() && $owner !== 'mine', fn (Builder $query) => $query->where('user_id', $user->id));
    }

    /**
     * Тариф пространства ограничивает число активных форм: новая, копия и возврат из архива проходят одну проверку.
     */
    private function ensureFormFits(Request $request): void
    {
        $workspace = $request->user()->workspace;
        $tariffs = app(Tariffs::class);

        if (! $tariffs->canActivateForm($workspace)) {
            throw ValidationException::withMessages(['plan' => $tariffs->formLimitMessage($workspace)]);
        }
    }

    private function resource(Form $form): FormResource
    {
        return new FormResource($form->load(['blocks', 'user'])->loadCount(['views', 'completedLeads']));
    }
}

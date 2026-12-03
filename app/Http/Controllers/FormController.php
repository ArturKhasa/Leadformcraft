<?php

namespace App\Http\Controllers;

use App\Enums\BlockType;
use App\Enums\FormStatus;
use App\Http\Requests\UpdateFormRequest;
use App\Http\Resources\FormResource;
use App\Models\Form;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FormController extends Controller
{
    private const array DEFAULT_BLOCKS = [BlockType::InputFirstName, BlockType::InputPhone];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(FormStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['created', 'updated', 'name'])],
        ]);

        $forms = $request->user()->forms()
            ->where('status', $filters['status'] ?? FormStatus::Active->value)
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(addcslashes($search, '%_\\')).'%']);
            })
            ->withCount(['views', 'completedLeads']);

        match ($filters['sort'] ?? 'created') {
            'name' => $forms->orderBy('name')->orderBy('id'),
            'updated' => $forms->orderByDesc('updated_at')->orderBy('id'),
            default => $forms->orderByDesc('created_at')->orderBy('id'),
        };

        $totals = $request->user()->forms()->toBase()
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
        $form = DB::transaction(function () use ($request): Form {
            $form = $request->user()->forms()->create(['name' => 'Лид-форма '.now()->toDateString()]);

            foreach (self::DEFAULT_BLOCKS as $position => $type) {
                $form->blocks()->create(['type' => $type, 'position' => $position + 1, 'data' => $type->defaultData()]);
            }

            return $form;
        });

        return $this->resource($form)->response()->setStatusCode(201);
    }

    public function show(Form $form): FormResource
    {
        return $this->resource($form);
    }

    public function update(UpdateFormRequest $request, Form $form): FormResource
    {
        $form->update($request->columns());

        return $this->resource($form);
    }

    public function destroy(Form $form): JsonResponse
    {
        $form->delete();

        return response()->json(status: 204);
    }

    private function resource(Form $form): FormResource
    {
        return new FormResource($form->load('blocks')->loadCount(['views', 'completedLeads']));
    }
}

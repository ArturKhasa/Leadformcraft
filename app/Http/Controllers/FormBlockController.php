<?php

namespace App\Http\Controllers;

use App\Enums\BlockType;
use App\Http\Requests\UpdateFormBlockRequest;
use App\Http\Resources\FormBlockResource;
use App\Models\Form;
use App\Models\FormBlock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormBlockController extends Controller
{
    private const int MAX_BLOCKS = 50;

    public function store(Request $request, Form $form): AnonymousResourceCollection
    {
        $data = $request->validate([
            'types' => ['required', 'array', 'min:1', 'max:10'],
            'types.*' => ['required', Rule::enum(BlockType::class)],
        ]);

        DB::transaction(function () use ($form, $data): void {
            $existing = $form->blocks()->lockForUpdate()->get();
            $position = (int) $existing->max('position');
            $usedTypes = $existing->pluck('type')->all();
            $count = $existing->count();

            foreach ($data['types'] as $value) {
                $type = BlockType::from($value);

                if ($type->isContact() && in_array($type, $usedTypes, true)) {
                    continue;
                }

                if (++$count > self::MAX_BLOCKS) {
                    throw ValidationException::withMessages(['types' => 'В форме может быть не больше '.self::MAX_BLOCKS.' блоков.']);
                }

                $form->blocks()->create(['type' => $type, 'position' => ++$position, 'data' => $type->defaultData()]);
                $usedTypes[] = $type;
            }
        });

        return FormBlockResource::collection($form->blocks()->get());
    }

    public function update(UpdateFormBlockRequest $request, Form $form, FormBlock $block): FormBlockResource
    {
        $block->update(['data' => $request->blockData()]);
        $form->touch();

        return new FormBlockResource($block);
    }

    public function destroy(Form $form, FormBlock $block): JsonResponse
    {
        $block->delete();
        $form->touch();

        return response()->json(status: 204);
    }

    public function reorder(Request $request, Form $form): AnonymousResourceCollection
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($form, $data): void {
            $blocks = $form->blocks()->lockForUpdate()->get()->keyBy('id');

            if ($blocks->count() !== count($data['ids']) || $blocks->keys()->diff($data['ids'])->isNotEmpty()) {
                throw ValidationException::withMessages(['ids' => 'Список блоков устарел. Обновите страницу.']);
            }

            foreach ($data['ids'] as $index => $id) {
                $blocks[$id]->update(['position' => $index + 1]);
            }
        });

        $form->touch();

        return FormBlockResource::collection($form->blocks()->get());
    }
}

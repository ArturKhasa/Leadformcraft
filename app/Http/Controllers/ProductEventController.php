<?php

namespace App\Http\Controllers;

use App\Enums\ProductEventName;
use App\Models\Form;
use App\Support\ProductEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProductEventController extends Controller
{
    /**
     * Браузер сообщает о шаге, который виден только ему: открыл «Поделиться», скопировал ссылку, открыл тариф.
     */
    public function store(Request $request, ProductEvents $events): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', Rule::in(array_column(array_filter(ProductEventName::cases(), fn (ProductEventName $name): bool => $name->isReportedByBrowser()), 'value'))],
            'formId' => ['nullable', 'uuid'],
        ]);

        $form = isset($data['formId']) ? Form::find($data['formId']) : null;

        if ($form !== null) {
            Gate::authorize('view', $form);
        }

        $events->record($request->user(), ProductEventName::from($data['name']), $form);

        return response()->json(status: 204);
    }
}

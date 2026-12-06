<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Support\Tariffs\YooKassa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YooKassaWebhookController extends Controller
{
    /**
     * Уведомление ЮKassa о платеже. Телу не доверяем: из него берётся только id, статус перепроверяется в ЮKassa.
     * Ошибка сверки отдаёт 500, и ЮKassa повторит уведомление позже.
     */
    public function __invoke(Request $request, YooKassa $yooKassa): JsonResponse
    {
        $id = $request->input('object.id');
        $payment = is_string($id) && $yooKassa->isEnabled()
            ? Payment::query()->where('provider_payment_id', $id)->first()
            : null;

        if ($payment !== null) {
            $yooKassa->sync($payment);
        }

        return response()->json(['ok' => true]);
    }
}

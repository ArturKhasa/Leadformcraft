<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Workspace;
use App\Support\Tariffs\Plan;
use App\Support\Tariffs\Tariffs;
use App\Support\Tariffs\YooKassa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class WorkspaceTariffController extends Controller
{
    public function __construct(private readonly Tariffs $tariffs, private readonly YooKassa $yooKassa) {}

    /**
     * Тариф пространства, расход лимитов и цены. Платежи видит только админ.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $workspace = $user->workspace;
        $plan = $this->tariffs->planOf($workspace);
        $subscription = $this->tariffs->activeSubscription($workspace);
        $periodStart = $this->tariffs->periodStart($workspace);
        $payments = $user->isAdmin() ? $workspace->payments()->latest()->orderBy('id')->limit(30)->get() : collect();

        return response()->json([
            'plan' => $this->planData($plan),
            'subscription' => $subscription === null ? null : [
                'startsAt' => $subscription->starts_at,
                'expiresAt' => $subscription->expires_at,
                'daysLeft' => (int) ceil(now()->diffInDays($subscription->expires_at)),
            ],
            'usage' => $this->tariffs->usage($workspace),
            'period' => [
                'startsAt' => $periodStart,
                'endsAt' => $periodStart->addDays(Tariffs::LEADS_PERIOD_DAYS),
            ],
            'plans' => $this->tariffs->plans()->values()->map(fn (Plan $item): array => [
                ...$this->planData($item),
                'prices' => collect(config('tariffs.periods'))->keys()
                    ->map(fn (int $days): array => $this->tariffs->quote($workspace, $item, $days))
                    ->all(),
            ]),
            'pendingPayment' => ($pending = $payments->firstWhere('status', PaymentStatus::Pending)) ? new PaymentResource($pending) : null,
            'payments' => PaymentResource::collection($payments),
            'paymentContact' => config('tariffs.payment_contact'),
            'canManage' => $user->isAdmin(),
            // Бесплатный тариф после окончания оплаты включается только в первом пространстве владельца
            'isFirst' => $workspace->isFirstOfOwner(),
        ]);
    }

    /**
     * Админ выбирает тариф и срок: создаётся запрос на оплату, прежний неоплаченный отменяется.
     * С подключённой ЮKassa в ответе приходит ссылка на оплату по СБП.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in($this->tariffs->plans()->reject->isFree()->keys())],
            'days' => ['required', 'integer', Rule::in(array_keys(config('tariffs.periods')))],
        ]);

        $workspace = $request->user()->workspace;
        $quote = $this->tariffs->quote($workspace, $this->tariffs->plan($data['plan']), (int) $data['days']);

        $payment = DB::transaction(function () use ($request, $workspace, $data, $quote): Payment {
            Workspace::whereKey($workspace->id)->lockForUpdate()->first();
            $workspace->payments()->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Canceled]);

            return $workspace->payments()->create([
                'user_id' => $request->user()->id,
                'plan_code' => $data['plan'],
                'period_days' => (int) $data['days'],
                'amount' => $quote['amountDue'],
                'status' => PaymentStatus::Pending,
            ]);
        });

        if ($payment->amount === 0) {
            // Остаток прежнего тарифа покрыл цену целиком — платить нечего.
            $this->tariffs->confirm($payment);
        } elseif ($this->yooKassa->isEnabled()) {
            try {
                $this->yooKassa->start($payment, url("/tariff?payment={$payment->id}"));
            } catch (Throwable $exception) {
                report($exception);
                $payment->update(['status' => PaymentStatus::Canceled]);

                return response()->json(['message' => 'Не удалось создать платёж. Попробуйте ещё раз чуть позже.'], 502);
            }
        }

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    /**
     * Сверка платежа с ЮKassa: страница зовёт её, когда админ вернулся после оплаты.
     */
    public function sync(Request $request, string $payment): PaymentResource|JsonResponse
    {
        $payment = $request->user()->workspace->payments()->findOrFail($payment);

        if ($this->yooKassa->isEnabled()) {
            try {
                $payment = $this->yooKassa->sync($payment);
            } catch (Throwable $exception) {
                report($exception);

                return response()->json(['message' => 'Не удалось проверить платёж. Попробуйте обновить страницу.'], 502);
            }
        }

        return new PaymentResource($payment);
    }

    /**
     * Отмена неоплаченного запроса.
     */
    public function destroy(Request $request, string $payment): JsonResponse
    {
        $request->user()->workspace->payments()
            ->where('status', PaymentStatus::Pending)
            ->findOrFail($payment)
            ->update(['status' => PaymentStatus::Canceled]);

        return response()->json(status: 204);
    }

    /**
     * Отказ от оплаченного тарифа: сразу действует бесплатный, деньги за остаток периода не возвращаются.
     */
    public function cancel(Request $request): JsonResponse
    {
        $this->tariffs->cancel($request->user()->workspace);

        return response()->json(status: 204);
    }

    /**
     * @return array{code: string, name: string, maxForms: int|null, maxLeads: int|null, isFree: bool}
     */
    private function planData(Plan $plan): array
    {
        return [
            'code' => $plan->code,
            'name' => $plan->name,
            'maxForms' => $plan->maxForms,
            'maxLeads' => $plan->maxLeads,
            'isFree' => $plan->isFree(),
        ];
    }
}

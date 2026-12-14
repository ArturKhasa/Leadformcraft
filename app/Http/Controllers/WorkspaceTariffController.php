<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Enums\ProductEventName;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Workspace;
use App\Support\ProductEvents;
use App\Support\Tariffs\CompanyLookup;
use App\Support\Tariffs\Invoices;
use App\Support\Tariffs\Plan;
use App\Support\Tariffs\Tariffs;
use App\Support\Tariffs\YooKassa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class WorkspaceTariffController extends Controller
{
    public function __construct(
        private readonly Tariffs $tariffs,
        private readonly YooKassa $yooKassa,
        private readonly Invoices $invoices,
        private readonly CompanyLookup $companies,
        private readonly ProductEvents $events,
    ) {}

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
            // По счёту оплачивается только старший тариф; null — счета не выставляются.
            'invoicePlan' => $this->invoices->isEnabled() ? $this->tariffs->top()->code : null,
            'companyLookup' => $this->companies->isEnabled(),
            'billingDetails' => $user->isAdmin() ? $workspace->billing_details : null,
            'canManage' => $user->isAdmin(),
            // Бесплатный тариф после окончания оплаты включается только в первом пространстве владельца
            'isFirst' => $workspace->isFirstOfOwner(),
        ]);
    }

    /**
     * Админ выбирает тариф и срок: создаётся запрос на оплату, прежний неоплаченный отменяется.
     * С подключённой ЮKassa в ответе приходит ссылка на оплату по СБП, а с byInvoice — ссылка на счёт для юрлица или ИП (только старший тариф).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in($this->tariffs->plans()->reject->isFree()->keys())],
            'days' => ['required', 'integer', Rule::in(array_keys(config('tariffs.periods')))],
            'byInvoice' => ['sometimes', 'boolean'],
            'buyer' => ['required_if_accepted:byInvoice', 'array'],
            'buyer.name' => ['required_if_accepted:byInvoice', 'string', 'max:255'],
            'buyer.inn' => ['required_if_accepted:byInvoice', 'string', 'regex:/^(\d{10}|\d{12})$/'],
            'buyer.kpp' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'buyer.address' => ['nullable', 'string', 'max:500'],
        ], [
            'buyer.inn.regex' => 'В ИНН должно быть 10 цифр (организация) или 12 (ИП).',
            'buyer.kpp.regex' => 'В КПП должно быть 9 цифр.',
        ], [
            'buyer' => 'реквизиты',
            'buyer.name' => 'название',
            'buyer.inn' => 'ИНН',
            'buyer.kpp' => 'КПП',
            'buyer.address' => 'адрес',
        ]);

        $byInvoice = $request->boolean('byInvoice');

        if ($byInvoice && ! $this->invoices->isEnabled()) {
            throw ValidationException::withMessages(['byInvoice' => 'Оплата по счёту пока недоступна.']);
        }

        if ($byInvoice && $data['plan'] !== $this->tariffs->top()->code) {
            throw ValidationException::withMessages(['byInvoice' => "По счёту можно оплатить только тариф «{$this->tariffs->top()->name}»."]);
        }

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

        $this->events->record($request->user(), ProductEventName::PaymentStarted);

        if ($payment->amount === 0) {
            // Остаток прежнего тарифа покрыл цену целиком — платить нечего.
            $this->tariffs->confirm($payment);
        } elseif ($byInvoice) {
            $this->invoices->issue($payment->setRelation('workspace', $workspace), $data['buyer']);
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
     * Реквизиты плательщика по ИНН — для счёта. 404, если по ИНН никого нет или поиск не подключён.
     */
    public function company(Request $request): JsonResponse
    {
        $data = $request->validate(['inn' => ['required', 'string', 'regex:/^(\d{10}|\d{12})$/']]);

        abort_unless($this->companies->isEnabled(), 404);

        try {
            $company = $this->companies->find($data['inn']);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Не удалось найти реквизиты по ИНН. Заполните их вручную.'], 502);
        }

        if ($company === null) {
            return response()->json(['message' => 'По этому ИНН никого не нашли. Проверьте его или заполните реквизиты вручную.'], 404);
        }

        return response()->json($company);
    }

    /**
     * Счёт на оплату — страница для печати и сохранения в PDF. Остаётся доступной и после оплаты или отмены.
     */
    public function invoice(Request $request, string $payment): View
    {
        $payment = $request->user()->workspace->payments()->whereNotNull('invoice_number')->findOrFail($payment);

        return view('invoice', ['invoice' => $this->invoices->data($payment)]);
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

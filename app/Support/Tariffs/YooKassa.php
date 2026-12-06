<?php

namespace App\Support\Tariffs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Оплата тарифа через ЮKassa по СБП: создаёт платёж и сверяет его судьбу с ЮKassa.
 */
final class YooKassa
{
    public function __construct(private readonly Tariffs $tariffs) {}

    /**
     * Без ключей магазина оплата идёт вручную, через tariffs:confirm.
     */
    public function isEnabled(): bool
    {
        return filled(config('services.yookassa.shop_id')) && filled(config('services.yookassa.secret_key'));
    }

    /**
     * Создаёт платёж в ЮKassa и запоминает ссылку, по которой админ платит.
     *
     * @throws RequestException|ConnectionException
     */
    public function start(Payment $payment, string $returnUrl): void
    {
        $planName = $this->tariffs->plan($payment->plan_code)?->name ?? $payment->plan_code;

        $amount = ['value' => number_format($payment->amount, 2, '.', ''), 'currency' => 'RUB'];
        $description = "Тариф «{$planName}» на {$payment->period_days} дней";

        $remote = $this->http()
            ->withHeader('Idempotence-Key', $payment->id)
            ->post('payments', [
                'amount' => $amount,
                'capture' => true,
                'payment_method_data' => ['type' => 'sbp'],
                'confirmation' => ['type' => 'redirect', 'return_url' => $returnUrl],
                'description' => $description,
                'metadata' => ['payment_id' => $payment->id],
                // Чек по 54-ФЗ: ЮKassa отправит его на почту админа, который платит.
                'receipt' => [
                    'customer' => ['email' => $payment->user->email],
                    'items' => [[
                        'description' => $description,
                        'quantity' => '1.00',
                        'amount' => $amount,
                        'vat_code' => (int) config('services.yookassa.vat_code'),
                        'payment_subject' => 'service',
                        'payment_mode' => 'full_payment',
                    ]],
                ],
            ])
            ->throw()
            ->json();

        $payment->forceFill([
            'provider_payment_id' => $remote['id'],
            'confirmation_url' => $remote['confirmation']['confirmation_url'] ?? null,
        ])->save();
    }

    /**
     * Спрашивает у ЮKassa, что с платежом: оплаченный включает тариф, отменённый закрывает запрос.
     * Статус берётся только из ответа ЮKassa, поэтому уведомлению достаточно назвать платёж.
     *
     * @throws RequestException|ConnectionException
     */
    public function sync(Payment $payment): Payment
    {
        if ($payment->provider_payment_id === null || $payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        $remote = $this->http()->get("payments/{$payment->provider_payment_id}")->throw()->json();
        $status = $remote['status'] ?? null;
        $isPaidInFull = $status === 'succeeded'
            && ($remote['paid'] ?? false) === true
            && ($remote['amount']['currency'] ?? null) === 'RUB'
            && (int) round((float) ($remote['amount']['value'] ?? 0)) === $payment->amount;

        if (! $isPaidInFull && $status !== 'canceled') {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $isPaidInFull): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === PaymentStatus::Paid) {
                return $locked;
            }

            $locked->forceFill(['confirmation_url' => null]);

            if ($isPaidInFull) {
                // Деньги пришли — тариф включается, даже если запрос успели отменить или заменить другим.
                $this->tariffs->confirm($locked);
            } else {
                $locked->forceFill(['status' => PaymentStatus::Canceled])->save();
            }

            return $locked;
        });
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.yookassa.api_url'))
            ->withBasicAuth(config('services.yookassa.shop_id'), config('services.yookassa.secret_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }
}

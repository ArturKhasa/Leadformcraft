<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tariffs:payments')]
#[Description('Показывает запросы на оплату тарифа, которые ждут подтверждения')]
class ListTariffPayments extends Command
{
    public function handle(): int
    {
        $payments = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->with(['workspace', 'user'])
            ->oldest()
            ->orderBy('id')
            ->get();

        if ($payments->isEmpty()) {
            $this->info('Неоплаченных запросов нет.');

            return self::SUCCESS;
        }

        $this->table(
            ['Запрос', 'Пространство', 'Кто запросил', 'Тариф', 'Дней', 'Сумма, ₽', 'Счёт', 'Создан'],
            $payments->map(fn (Payment $payment): array => [
                $payment->id,
                $payment->workspace->name,
                $payment->user?->email ?? '—',
                $payment->plan_code,
                $payment->period_days,
                $payment->amount,
                $payment->invoice_number === null ? '—' : "{$payment->invoiceLabel()}, ИНН {$payment->buyer['inn']}",
                $payment->created_at->format('d.m.Y H:i'),
            ]),
        );

        return self::SUCCESS;
    }
}

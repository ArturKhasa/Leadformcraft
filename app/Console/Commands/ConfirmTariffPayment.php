<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\Tariffs\Tariffs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tariffs:confirm {payment : Id запроса из tariffs:payments}')]
#[Description('Подтверждает оплату и включает тариф пространству')]
class ConfirmTariffPayment extends Command
{
    public function handle(Tariffs $tariffs): int
    {
        $payment = Payment::query()->with('workspace')->find($this->argument('payment'));

        if ($payment === null || $payment->status !== PaymentStatus::Pending) {
            $this->error('Запрос не найден или уже обработан. Список ожидающих: php artisan tariffs:payments');

            return self::FAILURE;
        }

        $subscription = $tariffs->confirm($payment);

        $this->info("Пространству «{$payment->workspace->name}» включён тариф {$subscription->plan_code} до {$subscription->expires_at->format('d.m.Y')}.");

        return self::SUCCESS;
    }
}

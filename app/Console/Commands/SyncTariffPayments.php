<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Support\Tariffs\YooKassa;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('tariffs:sync-payments')]
#[Description('Сверяет незавершённые платежи с ЮKassa — на случай, если уведомление не дошло')]
class SyncTariffPayments extends Command
{
    public function handle(YooKassa $yooKassa): int
    {
        if (! $yooKassa->isEnabled()) {
            return self::SUCCESS;
        }

        $payments = Payment::query()
            ->whereNotNull('provider_payment_id')
            ->whereNotNull('confirmation_url')
            ->where('created_at', '>=', now()->subDays(7))
            ->get();

        foreach ($payments as $payment) {
            try {
                $yooKassa->sync($payment);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return self::SUCCESS;
    }
}

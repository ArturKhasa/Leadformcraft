<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Workspace;
use App\Support\Tariffs\Tariffs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('tariffs:grant {workspace : Id пространства} {plan : Код тарифа из config/tariffs.php} {--days=30 : На сколько дней}')]
#[Description('Включает пространству тариф без запроса на оплату (подарок, оплата по счёту)')]
class GrantTariff extends Command
{
    public function handle(Tariffs $tariffs): int
    {
        $workspace = Workspace::find($this->argument('workspace'));
        $plan = $tariffs->plan((string) $this->argument('plan'));
        $days = (int) $this->option('days');

        if ($workspace === null) {
            $this->error('Пространство не найдено.');

            return self::FAILURE;
        }

        if ($plan === null || $plan->isFree() || $days < 1 || $days > 3660) {
            $this->error('Укажите платный тариф ('.$tariffs->plans()->reject->isFree()->keys()->implode(', ').') и срок от 1 дня.');

            return self::FAILURE;
        }

        $subscription = DB::transaction(function () use ($tariffs, $workspace, $plan, $days) {
            // Запись в истории платежей с нулевой суммой: админ пространства видит, откуда взялся тариф.
            $workspace->payments()->create([
                'plan_code' => $plan->code,
                'period_days' => $days,
                'amount' => 0,
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);

            return $tariffs->activate($workspace, $plan, $days);
        });

        $this->info("Пространству «{$workspace->name}» включён тариф «{$plan->name}» до {$subscription->expires_at->format('d.m.Y')}.");

        return self::SUCCESS;
    }
}

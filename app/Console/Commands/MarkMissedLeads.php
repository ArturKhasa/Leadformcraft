<?php

namespace App\Console\Commands;

use App\Enums\LeadStatus;
use App\Enums\WebhookEvent;
use App\Models\Lead;
use App\Support\WebhookDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leads:mark-missed')]
#[Description('Помечает брошенные черновики заявок упущенными и отправляет по ним webhook')]
class MarkMissedLeads extends Command
{
    public function handle(WebhookDispatcher $webhooks): int
    {
        $threshold = now()->subMinutes(config('leadforms.missed_after_minutes'));
        $marked = 0;

        Lead::query()
            ->where('status', LeadStatus::Draft)
            ->where('updated_at', '<=', $threshold)
            ->with('form')
            ->chunkById(200, function ($leads) use ($webhooks, &$marked): void {
                foreach ($leads as $lead) {
                    $updated = Lead::whereKey($lead->id)
                        ->where('status', LeadStatus::Draft)
                        ->update(['status' => LeadStatus::Missed, 'missed_at' => now()]);

                    if ($updated === 0) {
                        continue;
                    }

                    $webhooks->dispatch($lead->refresh(), WebhookEvent::LeadMissed);
                    $marked++;
                }
            });

        $this->info("Упущенных заявок: {$marked}");

        return self::SUCCESS;
    }
}

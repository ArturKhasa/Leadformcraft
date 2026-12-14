<?php

namespace App\Console\Commands;

use App\Enums\FormStatus;
use App\Mail\FirstLeadReminderMail;
use App\Models\Form;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('onboarding:remind')]
#[Description('Напоминает владельцам пространств без единой заявки разместить форму')]
class SendFirstLeadReminders extends Command
{
    /** Через сколько часов после регистрации уходит напоминание. */
    private const int AFTER_HOURS = 24;

    /** Тем, кто зарегистрировался раньше, уже не пишем. */
    private const int NOT_OLDER_THAN_DAYS = 14;

    public function handle(): int
    {
        $sent = 0;

        User::query()
            ->whereNull('first_lead_reminded_at')
            ->whereBetween('created_at', [now()->subDays(self::NOT_OLDER_THAN_DAYS), now()->subHours(self::AFTER_HOURS)])
            ->whereHas('ownedWorkspaces')
            ->whereDoesntHave('ownedWorkspaces.forms.completedLeads')
            ->chunkById(100, function ($users) use (&$sent): void {
                foreach ($users as $user) {
                    // Отметка ставится до отправки и только один раз: повторный запуск не пришлёт второе письмо.
                    if (User::whereKey($user->id)->whereNull('first_lead_reminded_at')->update(['first_lead_reminded_at' => now()]) === 0) {
                        continue;
                    }

                    Mail::to($user)->send(new FirstLeadReminderMail($user, $this->formToShare($user)));
                    $sent++;
                }
            });

        $this->info("Напоминаний отправлено: {$sent}");

        return self::SUCCESS;
    }

    /**
     * Последняя активная форма в пространствах пользователя; null — форм нет.
     */
    private function formToShare(User $user): ?Form
    {
        return Form::query()
            ->whereIn('workspace_id', $user->ownedWorkspaces()->select('id'))
            ->where('status', FormStatus::Active)
            ->latest()
            ->orderBy('id')
            ->first();
    }
}

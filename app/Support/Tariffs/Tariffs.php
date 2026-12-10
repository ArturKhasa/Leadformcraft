<?php

namespace App\Support\Tariffs;

use App\Enums\FormStatus;
use App\Enums\LeadStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookEvent;
use App\Jobs\SendMetrikaConversion;
use App\Models\Form;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\WebhookDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Тариф пространства: какой действует, сколько из лимитов израсходовано, сколько стоит переход.
 */
final class Tariffs
{
    /** Лимит заявок считается за такие отрезки, начиная со старта тарифа. */
    public const int LEADS_PERIOD_DAYS = 30;

    /** Код состояния «тариф не оплачен» — в config/tariffs.php его нет. */
    public const string UNPAID = 'none';

    public function __construct(private readonly WebhookDispatcher $webhooks) {}

    /**
     * @return Collection<string, Plan>
     */
    public function plans(): Collection
    {
        $position = 0;

        return collect(config('tariffs.plans'))->map(fn (array $plan, string $code): Plan => new Plan(
            code: $code,
            name: $plan['name'],
            position: ++$position,
            maxForms: $plan['max_forms'],
            maxLeads: $plan['max_leads'],
            price: $plan['price'],
        ));
    }

    public function plan(string $code): ?Plan
    {
        return $this->plans()->get($code);
    }

    /**
     * Самый старший тариф: только его можно оплатить по счёту.
     */
    public function top(): Plan
    {
        return $this->plans()->last();
    }

    public function free(): Plan
    {
        return $this->plan(config('tariffs.default')) ?? throw new LogicException('В config/tariffs.php нет тарифа по умолчанию.');
    }

    /**
     * Оплаченная подписка, срок которой ещё не вышел.
     */
    public function activeSubscription(Workspace $workspace): ?Subscription
    {
        $subscription = $workspace->subscription;

        return $subscription !== null && $subscription->isActive() && $this->plan($subscription->plan_code) !== null
            ? $subscription
            : null;
    }

    /**
     * Действующий тариф. Бесплатный положен только первому пространству владельца:
     * остальные без оплаты не принимают заявки и не создают формы.
     */
    public function planOf(Workspace $workspace): Plan
    {
        $subscription = $this->activeSubscription($workspace);

        if ($subscription !== null) {
            return $this->plan($subscription->plan_code);
        }

        return $workspace->isFirstOfOwner() ? $this->free() : $this->unpaid();
    }

    /**
     * Состояние дополнительного пространства без оплаченного тарифа.
     */
    public function unpaid(): Plan
    {
        return new Plan(code: self::UNPAID, name: 'Без тарифа', position: 0, maxForms: 0, maxLeads: 0, price: 0);
    }

    /**
     * Начало текущего 30-дневного отрезка, за который считается лимит заявок.
     * Отсчёт идёт от старта оплаченного тарифа, а на бесплатном — от конца последнего оплаченного или создания пространства.
     */
    public function periodStart(Workspace $workspace): CarbonImmutable
    {
        $anchor = $this->activeSubscription($workspace)?->starts_at
            ?? $workspace->subscription?->expires_at
            ?? CarbonImmutable::parse($workspace->created_at);

        $periods = intdiv(max((int) $anchor->diffInDays(now()), 0), self::LEADS_PERIOD_DAYS);

        return $anchor->addDays($periods * self::LEADS_PERIOD_DAYS);
    }

    /**
     * @return array{forms: int, leads: int, lockedLeads: int}
     */
    public function usage(Workspace $workspace): array
    {
        return [
            'forms' => $workspace->forms()->where('status', FormStatus::Active)->count(),
            'leads' => $this->countedLeads($workspace)->count(),
            'lockedLeads' => $this->workspaceLeads($workspace)->whereNotNull('locked_at')->count(),
        ];
    }

    /**
     * Можно ли сделать активной ещё одну форму.
     */
    public function canActivateForm(Workspace $workspace): bool
    {
        $limit = $this->planOf($workspace)->maxForms;

        return $limit === null || $workspace->forms()->where('status', FormStatus::Active)->count() < $limit;
    }

    public function formLimitMessage(Workspace $workspace): string
    {
        $plan = $this->planOf($workspace);

        if ($plan->code === self::UNPAID) {
            return 'Бесплатный тариф действует только в вашем первом пространстве. Чтобы создавать формы здесь, оплатите тариф в разделе «Тариф».';
        }

        return "На тарифе «{$plan->name}» может быть не больше {$plan->maxForms} активных форм. Отправьте лишние в архив или повысьте тариф.";
    }

    /**
     * Сколько заявок ещё поместится в лимит текущего отрезка; null — без ограничений.
     */
    public function leadsLeft(Workspace $workspace): ?int
    {
        $limit = $this->planOf($workspace)->maxLeads;

        return $limit === null ? null : max($limit - $this->countedLeads($workspace)->count(), 0);
    }

    /**
     * Цена тарифа на период для этого пространства.
     *
     * @return array{days: int, discountPercent: int, regularTotal: int, total: int, per30Days: int, savingsTotal: int, credit: int, amountDue: int}
     */
    public function quote(Workspace $workspace, Plan $plan, int $days): array
    {
        $discount = (int) config("tariffs.periods.{$days}");
        $regular = (int) round($plan->price * $days / 30);
        $total = (int) round($regular * (100 - $discount) / 100);
        $credit = min($this->unusedCredit($workspace, $plan), $total);

        return [
            'days' => $days,
            'discountPercent' => $discount,
            'regularTotal' => $regular,
            'total' => $total,
            'per30Days' => (int) round($total * 30 / $days),
            'savingsTotal' => $regular - $total,
            'credit' => $credit,
            'amountDue' => $total - $credit,
        ];
    }

    /**
     * Включает тариф на срок. Тот же тариф продлевается от конца оплаченного периода, другой начинается сразу.
     */
    public function activate(Workspace $workspace, Plan $plan, int $days): Subscription
    {
        $current = $this->activeSubscription($workspace);
        $isRenewal = $current !== null && $current->plan_code === $plan->code;

        $subscription = $workspace->subscription()->updateOrCreate([], [
            'plan_code' => $plan->code,
            'starts_at' => $isRenewal ? $current->starts_at : now(),
            'expires_at' => ($isRenewal ? $current->expires_at : CarbonImmutable::now())->addDays($days),
        ]);

        $workspace->setRelation('subscription', $subscription);
        $this->unlockLeads($workspace);

        return $subscription;
    }

    /**
     * Отмечает запрос оплаченным и включает тариф.
     */
    public function confirm(Payment $payment): Subscription
    {
        $plan = $this->plan($payment->plan_code) ?? throw new LogicException("Тарифа {$payment->plan_code} больше нет.");

        return DB::transaction(function () use ($payment, $plan): Subscription {
            $payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);

            // Переход на другой тариф, целиком покрытый остатком прежнего, покупкой не считается
            if ($payment->amount > 0 && $payment->user !== null) {
                SendMetrikaConversion::dispatchFor($payment->user, 'purchase', $payment->amount);
            }

            return $this->activate($payment->workspace, $plan, $payment->period_days);
        });
    }

    /**
     * Досрочно завершает оплаченный тариф: сразу действуют лимиты бесплатного.
     */
    public function cancel(Workspace $workspace): void
    {
        $this->activeSubscription($workspace)?->update(['expires_at' => now()]);
    }

    /**
     * Открывает скрытые заявки, которые помещаются в лимит действующего тарифа, и отправляет их в CRM.
     */
    public function unlockLeads(Workspace $workspace): int
    {
        $left = $this->leadsLeft($workspace);

        if ($left === 0) {
            return 0;
        }

        $leads = $this->workspaceLeads($workspace)
            ->whereNotNull('locked_at')
            ->with('form')
            ->orderBy('created_at')
            ->orderBy('id')
            ->when($left !== null, fn (Builder $query) => $query->limit($left))
            ->get();

        foreach ($leads as $lead) {
            $lead->forceFill(['locked_at' => null])->save();
            $this->webhooks->dispatch($lead, $lead->status === LeadStatus::Completed ? WebhookEvent::LeadCompleted : WebhookEvent::LeadMissed);
        }

        return $leads->count();
    }

    /**
     * Стоимость неиспользованных дней действующего тарифа: засчитывается при переходе на другой.
     */
    private function unusedCredit(Workspace $workspace, Plan $target): int
    {
        $subscription = $this->activeSubscription($workspace);

        if ($subscription === null || $subscription->plan_code === $target->code) {
            return 0;
        }

        $daysLeft = max((int) floor(now()->diffInDays($subscription->expires_at)), 0);

        return (int) floor($this->plan($subscription->plan_code)->price * $daysLeft / 30);
    }

    /**
     * @return Builder<Lead>
     */
    private function workspaceLeads(Workspace $workspace): Builder
    {
        return Lead::query()->whereIn('form_id', Form::query()->select('id')->where('workspace_id', $workspace->id));
    }

    /**
     * Отправленные и открытые заявки текущего отрезка — они расходуют лимит.
     *
     * @return Builder<Lead>
     */
    private function countedLeads(Workspace $workspace): Builder
    {
        return $this->workspaceLeads($workspace)
            ->where('status', LeadStatus::Completed)
            ->whereNull('locked_at')
            ->where('completed_at', '>=', $this->periodStart($workspace));
    }
}

<?php

namespace App\Enums;

/**
 * Шаги пользователя на пути к первой заявке и оплате.
 */
enum ProductEventName: string
{
    case FormCreated = 'form_created';
    case ShareOpened = 'share_opened';
    case LinkCopied = 'link_copied';
    case FirstLead = 'first_lead';
    case TariffOpened = 'tariff_opened';
    case PaymentStarted = 'payment_started';

    /**
     * О таких шагах знает только браузер, и он сообщает о них сам; остальные сервер записывает по факту.
     */
    public function isReportedByBrowser(): bool
    {
        return in_array($this, [self::ShareOpened, self::LinkCopied, self::TariffOpened], true);
    }

    /**
     * Ключ цели из config('services.yandex_metrika.goals'); null — в Метрику шаг не уходит.
     */
    public function metrikaGoal(): ?string
    {
        return match ($this) {
            self::FormCreated => 'form_created',
            self::LinkCopied => 'form_shared',
            self::FirstLead => 'first_lead',
            self::TariffOpened => 'tariff_opened',
            default => null,
        };
    }
}

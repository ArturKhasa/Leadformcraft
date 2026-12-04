<?php

namespace App\Enums;

enum PaymentStatus: string
{
    /** Админ выбрал тариф, оплата ещё не подтверждена. */
    case Pending = 'pending';

    case Paid = 'paid';

    case Canceled = 'canceled';
}

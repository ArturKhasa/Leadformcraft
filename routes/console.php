<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('leads:mark-missed')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tariffs:sync-payments')->everyFiveMinutes()->withoutOverlapping();
// Напоминание уходит один раз, поэтому без настоящей почты (MAIL_MAILER=log) не запускается: иначе оно сгорит в логе.
Schedule::command('onboarding:remind')->hourly()->withoutOverlapping()->when(fn (): bool => config('mail.default') !== 'log');

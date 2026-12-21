<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sent quotations past their validity date can no longer be accepted.
Schedule::command('quotations:expire')->dailyAt('00:20')->withoutOverlapping();

// Plan changes, ended periods (grace, expiry, automatic renewal) and renewal reminders.
Schedule::command('subscriptions:process')->hourlyAt(7)->withoutOverlapping();

// Safety net for missed webhooks: re-verify open payments and refunds with the gateways.
Schedule::command('payments:reconcile')->everyFifteenMinutes()->withoutOverlapping();

// Support requests resolved two weeks ago without a reply are closed.
Schedule::command('support:close-resolved')->dailyAt('02:40')->withoutOverlapping();

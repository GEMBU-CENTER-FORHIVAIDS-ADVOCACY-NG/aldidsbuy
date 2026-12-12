<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('shop:verify-balances')->dailyAt('02:00');
Schedule::command('shop:refresh-overdue-bills')->dailyAt('06:00');
Schedule::command('shop:remind-debtors')->weekdays()->dailyAt('09:00');
Schedule::command('shop:update-exchange-rates')->dailyAt('07:00');
Schedule::command('shop:retry-failed-messages')->hourly();
Schedule::command('shop:backup')->dailyAt('02:30');

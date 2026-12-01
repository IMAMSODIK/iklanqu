<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('settlements:generate')->dailyAt('01:00');
Schedule::command('settlements:remind')->dailyAt('08:00');
Schedule::command('partner:campaign-finish')->dailyAt('02:00');


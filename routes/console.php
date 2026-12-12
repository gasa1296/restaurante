<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('currency:sync-rates')
    ->everySixHours()
    ->withoutOverlapping()
    ->description('Sincronización automática de tasas de cambio oficiales (USD/VES y EUR/VES) cada 6 horas');

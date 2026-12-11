<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/*
| Бот обнаружения ошибок (App\Services\Monitoring). Расписание — здесь: app/Console/Kernel.php
| в этом скелете Laravel 11 не загружается. Время — по APP_TIMEZONE (Asia/Almaty).
*/
Schedule::command('app:monitoring:remind')->everyTenMinutes()->withoutOverlapping();
Schedule::command('app:monitoring:check-applications')->dailyAt('10:00');
Schedule::command('app:monitoring:weekly-digest')->weeklyOn(1, '09:00');

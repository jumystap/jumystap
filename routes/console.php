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
| withoutOverlapping(10): по умолчанию блокировка живёт сутки, и перезапуск планировщика
| посреди проверки (деплой) выключал бы её до следующего дня.
*/
Schedule::command('app:monitoring:remind')->everyTenMinutes()->withoutOverlapping(10);
Schedule::command('app:monitoring:check-applications')->dailyAt('10:00');
Schedule::command('app:monitoring:weekly-digest')->weeklyOn(1, '09:00');
Schedule::command('app:monitoring:check-activity')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('app:monitoring:check-sections')->everyFiveMinutes()->withoutOverlapping(10);
// Журнал действий в админке хранится monitoring.admin.audit_retention_days дней.
Schedule::command('model:prune', ['--model' => [\App\Models\AdminAction::class]])->dailyAt('03:30');

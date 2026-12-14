<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Всё расписание приложения — здесь. На сервере в crontab одна строка:
|   * * * * * cd /var/www/jumystap.kz && php artisan schedule:run >> /dev/null 2>&1
| Время — по APP_TIMEZONE (Asia/Almaty), не по часовому поясу сервера.
*/

// Сертификаты из Bitrix, пол по имени (Gender API), архивация — то, что раньше стояло
// отдельными строками в crontab сервера, с теми же временами.
Schedule::command('app:get-certificates work')->dailyAt('00:01');
Schedule::command('app:get-certificates digital')->dailyAt('01:01');
Schedule::command('app:delete-certificates work')->dailyAt('02:01');
Schedule::command('app:delete-certificates digital')->dailyAt('03:01');
Schedule::command('app:announcements:archive-old')->dailyAt('00:10');
Schedule::command('app:fix-gender 1')->dailyAt('12:45');
Schedule::command('app:fix-gender 2')->dailyAt('13:45');
Schedule::command('app:fix-gender 3')->dailyAt('14:35');
// Перепубликация 5 вакансий ТОП / СРОЧНО / постоянных в день (задача августа 2026). Расписание
// лежало в app/Console/Kernel.php, который в Laravel 11 не загружается, и не запускалось.
Schedule::command('app:announcements:republish')->dailyAt('07:00');
// Отложенная публикация: модератор принял вакансию и назначил время (по умолчанию 9 утра).
Schedule::command('app:announcements:publish-scheduled')->everyMinute()->withoutOverlapping(10);
// Точки на карте для старых адресов (фильтр «Работа рядом»): по 100 запросов к геокодеру за ночь,
// каждый адрес пробуется один раз. Когда разбирать нечего, команда геокодер не вызывает.
Schedule::command('app:announcement-addresses:geocode --limit=100')->dailyAt('04:00');

/*
| Бот обнаружения ошибок (App\Services\Monitoring).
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

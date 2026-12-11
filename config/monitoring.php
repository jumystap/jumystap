<?php

/*
| Бот обнаружения ошибок и подозрительной активности (App\Services\Monitoring).
| Пороги подобраны с запасом: часть пользователей сидит за NAT мобильных операторов
| (на один IP приходятся сотни тысяч посещений), поэтому уведомления только сообщают,
| ничего не блокируя.
*/
return [
    // Telegram-группа ответственных сотрудников.
    'alerts_chat_id' => env('TELEGRAM_ALERTS_CHAT_ID'),

    // Повторное уведомление о нерешённом инциденте, минут; null — без напоминаний.
    'reminder_minutes' => [
        'critical' => (int) env('MONITORING_REMIND_CRITICAL', 60),
        'high' => (int) env('MONITORING_REMIND_HIGH', 240),
        'medium' => (int) env('MONITORING_REMIND_MEDIUM', 1440),
        'low' => null,
    ],

    // Неудачные попытки входа за окно.
    'failed_logins' => [
        'per_ip' => (int) env('MONITORING_FAILED_LOGINS_PER_IP', 10),
        'per_phone' => (int) env('MONITORING_FAILED_LOGINS_PER_PHONE', 5),
        'window_minutes' => 15,
    ],

    // Регистрации с одного IP за окно.
    'registrations_per_ip' => [
        'limit' => (int) env('MONITORING_REGISTRATIONS_PER_IP', 5),
        'window_minutes' => 60,
    ],

    // Неудачные регистрации (ошибки валидации и сбои) по всему сайту за окно.
    'failed_registrations' => [
        'limit' => (int) env('MONITORING_FAILED_REGISTRATIONS', 30),
        'window_minutes' => 60,
    ],

    // Одинаковая заявка (телефон + курсы) повторно в течение этого времени — дубль.
    'duplicate_application_minutes' => 2,

    // Нет новых заявок / ответов опроса столько дней — тревога.
    'no_new_applications_days' => 7,
];

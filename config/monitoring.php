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
    // Сколько секунд ждать, пока параллельный запрос записывает тот же инцидент.
    'lock_wait_seconds' => 5,

    // Не больше per_type новых сообщений одного типа за окно, дальше — одна сводка.
    'flood' => [
        'per_type' => (int) env('MONITORING_FLOOD_PER_TYPE', 5),
        'window_minutes' => 10,
    ],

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

    // Активность по таблице visits: запросы одного пользователя / одного IP без входа
    // между проверками (раз в 5 минут). Если проверки не было дольше max_gap — окно сбрасывается.
    // Пороги — с запасом над пиками июня–октября 2026: 62 запроса за 5 мин. у пользователя, 411 у IP.
    'activity' => [
        'user_requests' => (int) env('MONITORING_USER_REQUESTS', 150),
        'guest_ip_requests' => (int) env('MONITORING_GUEST_IP_REQUESTS', 600),
        'max_gap_minutes' => 30,
    ],

    // Медленные ответы: count запросов к одному маршруту дольше threshold_ms за окно.
    'slow_requests' => [
        'threshold_ms' => (int) env('MONITORING_SLOW_MS', 3000),
        'count' => (int) env('MONITORING_SLOW_COUNT', 10),
        'window_minutes' => 15,
    ],

    // Проверка разделов изнутри (раз в 5 минут), адреса — относительно APP_URL.
    'sections' => [
        'paths' => [
            '/' => 'Главная',
            '/announcements' => 'Вакансии',
            '/employees' => 'Соискатели',
            '/ads' => 'Объявления',
            '/login' => 'Вход',
            '/register' => 'Регистрация',
        ],
        'timeout_seconds' => 15,
        'slow_ms' => (int) env('MONITORING_SECTION_SLOW_MS', 5000),
    ],

    // Ошибки JavaScript в браузере: одна и та же ошибка count раз за окно — инцидент.
    // Единичные ошибки — обычно расширения браузера и плохая сеть.
    'client_errors' => [
        'count' => (int) env('MONITORING_CLIENT_ERRORS', 5),
        // Отчёты принимаются без входа: с одного адреса можно «насочинять» ошибок. Настоящая
        // поломка видна многим — нужны отчёты хотя бы с min_ips разных IP.
        'min_ips' => 2,
        'window_minutes' => 30,
        'ignore' => [
            'ResizeObserver loop',
            'Script error',
            'Non-Error promise rejection',
            'chrome-extension://',
            'moz-extension://',
            'safari-extension://',
            'safari-web-extension://',
        ],
    ],

    'admin' => [
        // Удаления, блокировки и массовые действия одного админа за окно.
        'destructive_actions' => (int) env('MONITORING_ADMIN_DESTRUCTIVE', 20),
        'window_minutes' => 10,
        'exports_per_hour' => (int) env('MONITORING_ADMIN_EXPORTS', 5),
        'failed_logins' => (int) env('MONITORING_ADMIN_FAILED_LOGINS', 5),
        'failed_logins_window_minutes' => 15,
        // Вход с IP, которого у этого админа не было за столько дней.
        'new_ip_days' => 90,
        // Действия в это время (часы APP_TIMEZONE) — ночная активность.
        'night_hours' => [1, 6],
        // GET-маршруты, просмотр которых тоже пишется в журнал.
        'audited_reads' => [
            'admin.codes.index',
            'admin.placement-surveys.export',
        ],
        // Страницы с личными данными пользователей: каждый просмотр пишется в журнал, а слишком
        // много за 10 минут — инцидент (так выкачивают базу через админку).
        'user_data_reads' => [
            'admin.users.index',
            'admin.users.search',
            'admin.users.show',
            'admin.users.edit',
            'admin.users.info',
            'admin.dashboard',
            'admin.employees',
            'admin.employers',
            'admin.companies',
            'admin.resumes.index',
            'admin.resumes.show',
            'admin.resumes.edit',
            'admin.responses.index',
        ],
        'user_data_reads_per_10_minutes' => (int) env('MONITORING_ADMIN_USER_DATA_READS', 100),
        'audit_retention_days' => 365,
    ],
];

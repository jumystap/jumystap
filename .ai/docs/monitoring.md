# Module: Monitoring (бот ошибок)

## Назначение
Находит сбои и подозрительную активность, заводит **инцидент** и шлёт его в отдельный Telegram-чат
(`TELEGRAM_ALERTS_CHAT_ID`) с кнопками «🛠 В работу» / «✅ Устранено». Пока инцидент не устранён —
напоминания; по понедельникам — сводка за неделю. Список и смена статуса — `/admin/incidents`.

## Ключевые файлы
- Модель/таблица: `App\Models\Incident` (`incidents`), enum'ы `IncidentSeverity`, `IncidentStatus`.
- `app/Services/Monitoring/IncidentService.php` — `report()` (дедупликация по `fingerprint` среди
  открытых: повтор только увеличивает `occurrences`, сообщения нет), `reportException()`,
  `changeStatus()`, `resolveIfOpen()`, `remindUnresolved()`, `sendWeeklyDigest()`.
- `app/Services/Monitoring/IncidentNotifier.php` — тексты и кнопки (HTML, всё экранируется).
- `app/Services/Monitoring/SiteMonitor.php` — детекторы, их вызывают `UserController` (вход,
  регистрация), `FeedbackApplicationService`, `PlacementSurveyService`.
- Хук исключений — `bootstrap/app.php` (`withExceptions` → `reportException`; 404/419/валидацию
  Laravel не репортит). Кнопки — `App\Telegram\Handler::incidentProgress/incidentResolve`, они
  проверяют, что нажали в чате алертов.
- Пороги — `config/monitoring.php` (env `MONITORING_*`). Расписание — `routes/console.php`:
  `app:monitoring:remind` (каждые 10 мин), `app:monitoring:check-applications` (10:00),
  `app:monitoring:weekly-digest` (пн 09:00).
- Внешний сторож доступности (ставится на другой сервер) — `tools/uptime-watcher/`.

## Что ловится (фаза 1)
| Тип | Важность | Условие |
|---|---|---|
| `server_error` | high / critical (БД недоступна) | необработанное исключение |
| `failed_logins_ip` / `failed_logins_account` | high / medium | 10 с IP / 5 по номеру за 15 мин |
| `mass_registration_ip` | high | 5 аккаунтов с IP за 60 мин (`users.registration_ip`) |
| `failed_registrations_spike` / `registration_error` | medium / high | 30 неудач за 60 мин / исключение |
| `application_duplicate` / `application_not_delivered` | low / high | та же заявка за 2 мин / не ушла в Telegram |
| `no_new_feedback_applications` / `no_new_placement_surveys` | medium | нет заявок 7 дней; закрывается сам |

## Важно
- Счётчики — `RateLimiter` (кэш `database`). Если БД лежит, инцидент не сохранить: уходит прямое
  сообщение, троттлинг 10 мин в file-кэше.
- Пользователи сидят за CGNAT мобильных операторов — алерты по IP только информируют, ничего не блокируют.
- `users.ip` — это «ИП» (предприниматель), а не адрес; адрес регистрации — `registration_ip`.
- Пустой `TELEGRAM_ALERTS_CHAT_ID` — инциденты пишутся в БД и в лог, без сообщений.

## TODO (фаза 2)
Аномалии активности пользователей, журнал действий админов, проверки разделов, JS-ошибки из
браузера (сломанные кнопки/формы), медленные ответы.

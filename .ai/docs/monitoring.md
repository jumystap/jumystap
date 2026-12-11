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
  `app:monitoring:weekly-digest` (пн 09:00), `app:monitoring:check-activity` и
  `app:monitoring:check-sections` (каждые 5 мин).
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

## Что ловится (фаза 2)
| Тип | Важность | Условие |
|---|---|---|
| `user_activity_burst` / `ip_activity_burst` | medium | 150 запросов пользователя / 600 с IP без входа между проверками (5 мин) |
| `daily_limit_reached` | medium | упор в суточный лимит откликов (`/connect`) или обращений (`/ad/connect`) |
| `slow_responses` | medium | 10 ответов маршрута дольше 3 с за 15 мин (`MonitorSlowRequests`) |
| `section_unavailable` | high / medium (медленно) | раздел из `monitoring.sections` не открылся 2 проверки подряд; закрывается сам |
| `client_error` | medium | одна ошибка JS 5 раз за 30 мин и минимум с 2 IP; 502–504 при открытии страницы |
| `admin_failed_logins` | high | 5 неудачных входов в админку с IP за 15 мин |
| `admin_mass_actions` | high | 20 удалений/отклонений/массовых действий админа за 10 мин |
| `admin_mass_export` | medium | 5 выгрузок за час |
| `admin_new_ip` / `admin_password_changed` / `admin_night_activity` | low | вход с IP, которого не было 90 дней; смена чужого пароля; изменения с 01:00 до 06:00 |

- Активность считается по `visits` (её и так пишет `TrackVisits`) диапазоном id после последней
  проверки (`VisitRepository`): индекса по `created_at` там нет, таблица — миллионы строк. Пороги
  — с запасом над реальными пиками июня–октября 2026 (62 запроса за 5 мин у пользователя, 411 у IP).
- Журнал админки — таблица `admin_actions` (`AdminMonitor`, middleware `AuditAdminActions` на
  группах админки): входы, все не-GET и чувствительные GET (`monitoring.admin.audited_reads`:
  коды подтверждения, выгрузка, карточка пользователя). Пароли — `***`. Страница
  `/admin/audit-log` — только для роли admin. Хранение — 365 дней (`model:prune`, 03:30).
- Ошибки JS: `resources/js/utils/errorReporter.js` (подключён в `app.jsx`) → `POST
  /monitoring/client-error` (`throttle:30,1`). Шум (расширения, `Script error`) отсекается
  на сервере, отказы axios не шлются, 500 не шлются — их сервер уже записал сам.
- Не покрыто: модерация кнопками в Telegram (`App\Telegram\Handler`) в журнал не пишется.

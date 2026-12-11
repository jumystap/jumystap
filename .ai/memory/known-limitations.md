# Memory: Known limitations

- **CI/CD отсутствует.** Нет `.github/workflows`, `.gitlab-ci.yml`, Forge/Envoyer. Деплой — вручную
  или Docker. (TODO: добавить пайплайн pint+pest+build.)
- **Трекинг визитов синхронный.** `TrackVisits` пишет `Visit` синхронно в terminating-колбэке;
  `TrackVisitJob` существует, но постановка в очередь закомментирована. При росте трафика —
  кандидат на перевод в очередь.
- **config/database.php default = sqlite.** Расхождение с рабочим MySQL; полагаться только на
  `DB_CONNECTION` в `.env`.
- **Длинная сессия (~1 год).** `SESSION_LIFETIME=525600`. Учитывать при изменениях безопасности.
- **Смешанная админка.** Часть админ-экранов — Blade (`resources/views/admin/*`), часть — React
  (`Pages/Admin/*`). Нет единой карты соответствия.
- **Покрытие тестами частичное.** Есть тесты Auth, нескольких Services/Repositories/Controllers;
  большинство модулей (Ad, Resume, Certificate, Telegram, команды) не покрыты.
- **Локали — только ru/kz во фронте.** Несмотря на конвенцию `*_en` в БД, `public/locales/en` для
  react-i18next отсутствует; `ns` грузит ru/kz. Добавление en требует и locale-файлов.
- **Слабая типобезопасность фабрик.** Только `UserFactory`; тесты других сущностей требуют ручной
  подготовки данных.
- **`.env` обязателен и вне образа.** В Docker `.env` монтируется bind-маунтом; без него контейнеры
  не стартуют корректно.
- **Схема прода расходится с миграциями.** Колонки блоков вакансии (`announcement_requirements.requirement`,
  `announcement_responsibilities.responsibility`, `announcement_conditions.condition`) миграции создают
  как `longText`, а на проде они были `varchar(2000) NULL` — их меняли в обход миграций (найдено
  2026-12-11; выровнено миграцией `2026_12_11_000001_widen_announcement_section_columns`). Тесты такое
  не ловят: их база собирается из миграций. Перед изменением типов/длин колонок или лимитов
  валидации сверяйся с прод-дампом (`information_schema.COLUMNS`) и прогоняй миграцию на копии таблиц.
- **Пароли в старых логах.** До 2026-12-11 `UserController::store` писал в `laravel.log` весь запрос
  регистрации, включая пароль открытым текстом (с первого коммита 2024-08-28; лог один файл,
  `LOG_STACK=single`). Код исправлен (`$request->except(['password', ...])`, тест в
  `RegistrationTest`), но уже записанные строки остаются в логе на проде и в его бэкапах.
- **`Cache::increment` на database-кэше не создаёт ключ** — возвращает `false`. Для счётчиков —
  `RateLimiter::hit` или `get` + `put`.

## TODO для проверки кодом
- Реальные сроки жизни/троттлинг кодов верификации.
- Полный список переходов статусов `AdStatus`/`AnnouncementStatus`.

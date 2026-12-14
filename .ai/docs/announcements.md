# Module: Announcements (вакансии)

## Назначение
Размещение вакансий работодателями, модерация (через Telegram), отображение и архивация.

## Ключевые файлы
- Контроллер: `AnnouncementController` (`routes/web.php`: список, просмотр, CRUD под `auth`).
- Сервис/репозиторий: `AnnouncementService`, `AnnouncementRepository`.
- Модель: `Announcement` + дети `AnnouncementAdress`, `AnnouncementCondition`,
  `AnnouncementRequirement`, `AnnouncementResponsibility`; аудит `AnnouncementHistory`.
- Enum: `AnnouncementStatus` — ON_MODERATION(0), ACTIVE(1), BLOCKED(2), ARCHIVED(3).
  Observer: `AnnouncementObserver`. Rule: `CheckAnnouncementAuthor`.
- Реквесты: `AnnouncementCreateRequest`, `AnnouncementUpdateRequest`, `AnnouncementArchiveRequest`,
  `AnnouncementRepublishRequest`.
- Модерация: `app/Telegram/Handler.php` (accept → ACTIVE+published_at; reject → BLOCKED;
  acceptMorning → отложенная публикация в ближайшие 9:00).
- Команды: `ArchiveOldAnnouncementsCommand` (`app:announcements:archive-old`, >6 мес.),
  `PublishScheduledAnnouncementsCommand` (`app:announcements:publish-scheduled`, каждую минуту).
- Админ: `routes/admin.php` resource announcements; Blade `resources/views/admin/announcements/*`.
- Страницы: `Pages/Announcement.jsx`, `Pages/Announcements.jsx`, `Pages/Company/CreateAnnouncement.jsx`,
  `Pages/Company/UpdateAnnouncement.jsx`, `Pages/Company/CompanyAnnouncement.jsx`.
- Переводимые поля: `type_kz`/`type_ru` (мультиязычность по колонкам).

## Поток
Создание → модерация (Telegram-уведомление админам) → accept/reject → ACTIVE/BLOCKED →
история изменений → архивация по сроку.

## Отложенная публикация (`publish_at`)
Модератор принимает вакансию, но она выходит в назначенное время: в админке поле «Опубликовать в»
(кнопка-подсказка — ближайшие 09:00), в Telegram кнопка «Принять, выложить в 9:00». До этого времени
статус остаётся ON_MODERATION, а `publish_at` хранит время; `app:announcements:publish-scheduled`
ставит ACTIVE + `published_at` и обнуляет `publish_at`. Таймер отменяется: любой сменой статуса без
нового времени (`AnnouncementObserver::updating`) и правкой вакансии работодателем
(`AnnouncementController::update` — статус там уже «На модерации», поэтому явно). Уже активную
вакансию отложить нельзя; блокировка или архив в админке сбрасывают таймер без ошибки, а «время в
будущем» проверяется только у нового времени. Вакансии заблокированных и удалённых работодателей команда
не выкладывает (блокировка архивирует только активные, а отложенная числится «на модерации»). Расчёт «ближайших 9 утра» — `AnnouncementService::nextMorningPublication`,
по APP_TIMEZONE. Работодатель всё это время видит «На модерации».

## Поиск «Найти работу» (`/announcements`)
Фильтры собирает `AnnouncementController::index`, применяет `AnnouncementRepository::getAllActiveAnnouncements`;
на фронте — `Pages/Announcements.jsx` (шторка фильтров на мобильном, быстрые фильтры-«чипсы», колонка на
десктопе — новый фильтр добавлять во все три места и в чтение из URL). Удалёнка задаётся двумя способами:
график «Удаленная работа» (город обычно пустой) или город «Дистанционное» — оба учитывает
`Announcement::scopeRemote()` (константы `REMOTE_WORK_TIME`, `REMOTE_CITY`); фильтр — `?isRemote=1`.

## «Работа рядом» (`/announcements?lat=&lng=&radius=`)
Блок `Components/Map/NearbyMapFilter.jsx` над списком: точка по геолокации браузера или кликом по карте,
радиус из `AnnouncementRepository::NEARBY_RADII_KM` (1/3/5/10/25 км, по умолчанию 5; неизвестный → 5).
В URL координаты идут с тремя знаками (~100 м), а `TrackVisits` вырезает `lat`/`lng` из `visits.url` —
это часто местоположение человека. Репозиторий: `whereExists` по `announcement_adresses` (грубая рамка +
гаверсинус), `distance` — до ближайшего адреса вакансии, сортировка по нему (явный `sort=salary_high`
главнее); `getNearbyPoints` отдаёт до 300 меток для карты с учётом остальных фильтров. Вакансии без
координат в «рядом» не попадают: точка обязательна только с 2026-10-02, старым адресам координаты
проставляет `app:announcement-addresses:geocode` (`AnnouncementAddressGeocoder`: берёт только точные
объекты — дом, метро, POI — и только в городе вакансии; `--limit` = запросов к геокодеру, `--dry-run`).
Она стоит в расписании на 04:00 с `--limit=100`; каждый адрес пробуется один раз (`geocode_attempted_at`),
так что, когда старые адреса разобраны, команда геокодер не вызывает. Вакансию, вернувшуюся из архива
без правок, подхватит следующей ночью.

## Тесты
Unit: `tests/Unit/Services/AnnouncementServiceTest.php`, `tests/Unit/Repositories/AnnouncementRepositoryTest.php`.
Feature (`tests/Feature/Controllers/`): `AnnouncementPagesTest`, `AnnouncementResponseTest`,
`AnnouncementEducationTest`, `AnnouncementSectionLengthTest`, `AnnouncementRemoteFilterTest`,
`AnnouncementAddressTest`, `ScheduledPublicationTest` (отложенная публикация),
`AnnouncementNearbyFilterTest` (рядом); `tests/Feature/Console/GeocodeAnnouncementAddressesCommandTest`;
JS: `tests/js/NearbyMapFilter.test.jsx`.

## TODO / уточнить
- Точные условия/триггеры переходов между статусами (кто и когда ставит ARCHIVED помимо команды).

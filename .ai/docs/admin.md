# Module: Admin area

## Назначение
Панель администрирования: пользователи, объявления (ads), вакансии (announcements), сертификаты,
отклики, аналитика, аккаунт.

## Доступ
- Маршруты — `routes/admin.php` (включён из `web.php`). Гейт — `AdminMiddleware` (admin/moderator).
- Логин — `/admin/login` (`Admin\AuthController`).

## Ключевые файлы
- ⚠️ **`AdminController` лежит в КОРНЕ** `app/Http/Controllers/AdminController.php` (дашборды:
  employers/employees/companies/certificates), а НЕ в `Admin/`.
- Контроллеры `app/Http/Controllers/Admin/*`: `AccountController`, `AdController`, `AnalyticController`,
  `AnnouncementController`, `AuthController`, `CertificateController`, `HomeController`,
  `ResponseController`, `UserController`.
- Реквесты (`app/Http/Requests/Admin/`): `Ad/StoreAdRequest`, `Ad/UpdateAdRequest`,
  `Announcement/AnnouncementUpdateRequest`, `Certificate/CertificateStoreRequest`,
  `User/UserStoreRequest`, `User/UserUpdateRequest`, `User/UserProfileRequest`.
- View-слой: **смешанный** —
  - Blade: `resources/views/admin/*` (account, ads, analytics, announcements, certificates, users,
    layouts, partials).
  - React: `resources/js/Pages/Admin/*` (AdminLogin, AdminCertificates, AdminComponies,
    AdminEmployees, AdminEmployers) через `AdminLayout`.

## Важно
- Перед правкой админ-экрана определи технологию (Blade или Inertia/React) — они сосуществуют.
- Ресурсные маршруты: users, announcements, certificates, ads (с approve/reject/bulkAction).
- «Курсы в заявке» (`Admin\ApplicationCourseController`, Blade `admin/application-courses`): курсы
  формы «Оставить заявку»; toggle и сброс кэша — отдельные POST-маршруты. См. `.ai/memory/project-decisions.md`.

## TODO / уточнить
- Какие именно экраны на Blade, а какие на React — карта соответствия (составить при первой правке).

## Настройки → «Контакты и соцсети» (2026-12-16)
Telegram-канал, Instagram JOLTAP, YouTube, телефон и email поддержки — `SiteContactsService` (ключи
`contacts.*` в `settings`, начальные значения кладёт миграция `create_footer_links_table` через insertOrIgnore, кэш одним ключом `site_contacts`), форма `admin.settings.contacts.update`
(только admin, `Admin\Setting\ContactsUpdateRequest`; отдельная от формы «Технических работ», чтобы не
сбрасывать переключатель). На фронт — общий prop `contacts` (`HandleInertiaRequests`), читать через
`useContacts()` из `resources/js/utils/support.js`; из телефона там же собраны `tel:` и `wa.me`
(`supportWhatsappLink(contacts, text)` — свой текст сообщения). Номер в переводе `scam_report` — `{{phone}}`.
Не вынесено: юридический текст `Pages/Terms.jsx` (email оператора в соглашении) и неиспользуемый
ключ `faq.call_center2`.

## «Ссылки в футере» (`/admin/footer-links`, 2026-12-16)
Строки левой колонки сайта (`GuestLayout`, «футер»): `FooterLink` (title_ru/title_kz, `FooterLinkIcon`, url,
порядок, вкл/выкл), `FooterLinkService` → общий prop `footerLinks` (кэш одним ключом `footer_links`,
сбрасывается при сохранении/удалении). Только admin. Миграция создаёт прежние 4 строки (Telegram, Тех
поддержка, Instagram, YouTube) с пустой ссылкой: пустая ссылка у telegram/whatsapp/instagram/youtube/
phone/email берётся из «Контактов и соцсетей» в момент запроса (`FooterLinkIcon::contactKey`), так что
смена номера там меняет и футер. Новая иконка — case в `FooterLinkIcon` + компонент в `FOOTER_ICONS` в
`GuestLayout.jsx`. Тесты: `tests/Feature/Controllers/FooterLinksTest.php`.


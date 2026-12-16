# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## AI development infrastructure

This repo is prepared for long-term AI-assisted development. Read these before non-trivial work:

- `PROJECT_CONTEXT.md` — business domain, entities, roles, processes.
- `ARCHITECTURE.md` — layers, patterns, project tree, queues/events/API.
- `DEVELOPMENT_RULES.md` — coding rules derived from the real codebase.
- `AGENTS.md` — agent roles (also `Codex`/other tools read this file).
- `.ai/` — agents, skills, prompts, context, per-module docs (`.ai/docs/`), and memory
  (`.ai/memory/`: decisions, known limitations, common mistakes). When you learn a durable fact or
  make a decision, update the relevant `.ai/memory/*` file.

Some of those files predate later changes. This file was re-verified against the code on
2026-12-11; where they disagree, trust it: forms use Inertia `useForm` (not react-hook-form), the
admin UI is Blade, the whole schedule lives in `routes/console.php` (run by one `schedule:run` cron
line), and Pint must not be run repo-wide.

## Mandatory workflow

For any change (feature, bugfix, refactor — though refactors must be explicitly requested):

1. **Study the existing implementation** — read the relevant controller → service → repository →
   model chain and the matching `resources/js/Pages` / Blade view.
2. **Find similar examples** — locate a comparable feature already in the codebase and mirror its
   structure, naming, and patterns. Check `.ai/docs/` and `.ai/skills/`.
3. **Make a plan** — outline the change against `DEVELOPMENT_RULES.md`; note which layer each edit
   belongs to. Do not invent layers the project doesn't use (no Resources/Policies/Events/DTO).
4. **Implement** — thin controllers, logic in Services, queries in Repositories, validation in
   FormRequests, statuses via Enums, translatable fields via the `Multilingual` trait.
5. **Run tests** — Pest and Vitest (see Commands); add/update tests in the correct dir. The suite is
   fully green, so any red test is a regression.
6. **Check the build** — `npm run build` for frontend changes; Pint on the files you touched only.
7. **Self-review** — re-read the diff against `DEVELOPMENT_RULES.md` and the security rules in
   `.ai/context/security-rules.md`; confirm no business logic was changed beyond scope.

## Hard constraints

- Do not change unrelated existing business logic; do not refactor unless explicitly asked.
- Do not introduce new architectural layers or UI libraries inconsistent with the codebase.
- Add UI strings to **both** locales (`public/locales/ru` and `public/locales/kz`); never commit secrets.

## Project

JUMYSTAP — a Kazakh job/services marketplace (job seekers, employers, freelance ads). Laravel 11 backend with an Inertia.js + React (JSX) frontend, served as a single monorepo. PHP 8.2, Node + Vite. The runtime DB is MySQL (`DB_CONNECTION=mysql` in `.env.example`; `docker-compose.yml` runs `mysql:8.0`). Note `config/database.php` ships `default => 'sqlite'`, so the connection is decided solely by `DB_CONNECTION`.

The usual local setup runs PHP inside Docker: `docker-compose.override.yml` (auto-loaded) mounts the live code into the `app` container, so PHP edits apply without a rebuild. Setup, HMR and ports are in `DOCKER_DEV.md`; production in `DOCKER_PROD.md`. Compose services: `app` (php-fpm), `nginx`, `queue` (`queue:work`, database driver), `scheduler` (`schedule:work`), `mysql`. In production `docker/entrypoint.sh` runs `migrate --force` under `set -e` on start, so a failing migration keeps the site down (`route:cache` there is deliberately non-fatal).

## Commands

```bash
# PHP tooling runs in the app container
docker compose up -d
docker compose exec -T app php artisan <command>     # migrate, route:list, schedule:list, tinker…

# Frontend (host)
npm install
npm run dev            # Vite HMR — run WITHOUT --host (see DOCKER_DEV.md)
npm run build          # production assets into public/build

# PHP tests (Pest). They use a real MySQL database named `testing` — the migrations are
# MySQL-only (e.g. a url(191) prefix index), sqlite will not work. One-time setup:
#   docker compose exec mysql mysql -uroot -p -e "CREATE DATABASE IF NOT EXISTS testing; GRANT ALL ON testing.* TO '<DB_USERNAME>'@'%';"
docker compose exec -T app ./vendor/bin/pest                                   # all
docker compose exec -T app ./vendor/bin/pest tests/Feature/RouteNamesTest.php  # one file
docker compose exec -T app ./vendor/bin/pest --filter="part of a test name"   # one test

# JS tests (Vitest + jsdom + Testing Library): tests/js/**/*.test.{js,jsx}
npm test
npm test -- tests/js/connect.test.js

# PHP style. The repo as a whole is NOT Pint-clean (~160 files), so a bare `pint`
# rewrites lots of unrelated code — always pass the files you changed.
docker compose exec -T app ./vendor/bin/pint --test path/to/File.php
docker compose exec -T app ./vendor/bin/pint path/to/File.php

# Console commands (app/Console/Commands), run via `docker compose exec -T app`
php artisan app:get-certificates {work|digital}        # Bitrix certificate sync
php artisan app:update-certificates {work|digital}
php artisan app:delete-certificates {work|digital}
php artisan app:fix-gender {arg}                       # Gender API; the argument is required
php artisan app:announcements:archive-old              # archive vacancies not updated for 3 months (except top/urgent/permanent)
php artisan app:announcements:republish                # bump the oldest promoted vacancies
php artisan app:announcement-visits:backfill {--chunk=2000}
php artisan app:announcement-addresses:geocode {--limit=100} {--dry-run}  # map points for old addresses; nightly at 04:00, each address tried once
php artisan app:users:free-deleted-contacts {--dry-run}
```

## Architecture

### Request flow

1. Browser hits a route in `routes/web.php` (public + auth user area) or `routes/admin.php` (admin area, included from `web.php`). `routes/api.php` is small — sanctum user, phone/email verification codes (`/api/send-verification-code`, `/api/verify-code`), certificate API. `bootstrap/app.php` is the Laravel 11 application bootstrap and registers middleware.
2. Web routes are wrapped by Inertia (`HandleInertiaRequests` shares `auth.user` and `maintenanceBanner`). Admin routes additionally require `AdminMiddleware` (roles `ADMIN` and `MODERATOR`). Two other custom middleware run on every web request: `BlockedUserLogout` and `TrackVisits` (dispatches `TrackVisitJob` onto the database queue).
3. Controllers in `app/Http/Controllers` follow a **Controller → Service → Repository → Eloquent Model** layering. `Services/` holds business logic (e.g. `AnnouncementService`, `AdService`, `HomeService`), `Repositories/` holds query/persistence logic. New domain logic should slot into this pattern rather than living directly in controllers. Model observers exist: `AnnouncementObserver` writes an `AnnouncementHistory` row on every create/update.
4. Controllers respond with `Inertia::render('PageName', $props)`, which mounts `resources/js/Pages/PageName.jsx`.
5. Route names must be globally unique: `route:cache` fails on duplicates, and `tests/Feature/RouteNamesTest.php` enforces it. An unnamed route inside a `->name('x.')` group is named `x.`, so name every route in such groups.

### Inertia props are public

Everything passed to `Inertia::render` is serialized into the page HTML, readable without login. Users scraped employer phones this way, so:

- `User::$hidden` covers only `password`/`remember_token` — never serialize a full `User`; eager-load with a column list (`with('user:id,name')`) or `setVisible`.
- `Announcement::$hidden = ['phone']`; the owner's edit form re-exposes it with `makeVisible('phone')`.
- Vacancy phones and ad authors' profile phones are disclosed only via `POST /connect/{announcement_id}` and `POST /ad/connect/{ad_id}` (CSRF, 30 per rolling 24 h; repeating a contact with the same listing within 24 h is free). They answer with `Inertia::location()` to `wa.me`; percent-encode non-ASCII in such URLs, because the URL travels in the `X-Inertia-Location` header and browsers decode headers as Latin-1. An ad's own `phone` is public by design (seller contact). Details: `.ai/memory/project-decisions.md`.

### Admin area

- **Main admin — Blade + AdminLTE**: controllers in `app/Http/Controllers/Admin/`, views in `resources/views/admin/**` extending `admin.layouts.app`, login `/admin/login` (`Admin\AuthController`), home `/admin/index`. New admin screens go here.
- **Legacy React admin**: `AdminController` + `resources/js/Pages/Admin/*` still serves `/admin`, `/admin/employees`, `/admin/employers`, `/admin/companies`. Several pages it references no longer exist.

### Scheduling

All scheduled jobs live in `routes/console.php` (Laravel 11 skeleton; there is no `app/Console/Kernel.php` — it was dead code and was removed on 2026-12-13). Production runs them from a single crontab line, `* * * * * cd /var/www/jumystap.kz && php artisan schedule:run >> /dev/null 2>&1`, so times follow `APP_TIMEZONE` (Asia/Almaty), not the server's zone. Before that date the server crontab ran certificate sync, fix-gender and archive-old directly; when switching, replace those lines with the `schedule:run` line in the same deploy or they run twice. `tests/Feature/Console/ScheduleTest.php` pins every job and its time.

### Frontend (Inertia + React)

- Entry: `resources/js/app.jsx` creates the Inertia app and wraps it in `I18nextProvider`. Page resolution is `./Pages/${name}.jsx`. Ziggy's `@routes` exposes named routes to JS (`route()`).
- Path alias: `@/*` → `resources/js/*` (see `jsconfig.json`).
- UI stack: Tailwind CSS + Ant Design + Headless UI + lucide-react / react-icons. Avoid mixing redundant UI libs — match what neighboring components already use.
- Forms use Inertia's `useForm` (often inside an Ant Design `<Form>` for layout and rules); `react-hook-form` is installed but not used anywhere. Direct requests go through `axios`.
- Yes/no selects use string option values (`'0'`/`'1'`): map boolean props back to them when initialising a form, and store such answers in boolean columns with a cast — a `"0"` string is truthy in JS.
- Vite (`vite.config.js`) emits hashed filenames for cache busting; `__APP_VERSION__` (build timestamp) busts the cached locale JSON.

### Internationalization

The product is bilingual: Russian and Kazakh. Kazakh is spelled differently per layer:

| Layer | Kazakh code | Where |
|---|---|---|
| Frontend i18next | `kz` | `public/locales/{ru,kz}/<ns>.json`, `localStorage.i18nextLng` |
| Laravel locale | `kk` | `lang/{ru,kk}` (`lang/en` is only the framework fallback) |
| DB columns | `_kz` suffix | `name_ru` / `name_kz` |

- **Frontend**: namespaces in the `ns` array of `resources/js/i18n.js` are preloaded; any other namespace loads only when a component calls `useTranslation('<ns>')`, and `t(key, { ns })` on an unloaded namespace renders the raw key.
- **Backend locale** is set in `AppServiceProvider::boot` from the `X-Locale` header (axios, `resources/js/bootstrap.js`), else the `locale` cookie (plain navigations; kept in sync by `bootstrap.js` and the language switcher), else `ru`.
- **DB content**: `App\Traits\Multilingual` resolves `$model->name` to `name_<locale>` with `kk → kz` (`getTranslation`, `getTranslations` also available). There are no `*_en` columns.

### Domain glossary

**User** (`role_id` → `Roles`: employer 1, employee 2, company 3, admin 4, moderator 5, non_graduate 6; login by phone + password, phone verified by an SMS/email code stored in `codes`), **Announcement** (vacancy; children `AnnouncementAdress` [sic] / `AnnouncementCondition` / `AnnouncementRequirement` / `AnnouncementResponsibility`, plus `AnnouncementHistory`, `AnnouncementVisit`; `AnnouncementStatus`: 0 on moderation, 1 active, 2 blocked, 3 archived; soft-deleted), **Response** (a seeker's response to a vacancy), **Ad** (marketplace product/service; `AdPhoto`/`AdContact`/`AdCategory`/`AdStatusHistory`/`AdView`; `AdStatus`/`AdType`/`PriceType`), **UserResume** (the CV: moderation via `ResumeStatus`, PDF via dompdf, signed share links) — not to be confused with **Resume** (lightweight city/specialization preferences from `POST /resumes/send` that `HomeController` uses to rank the home feed), **Profession** (`App\Models\Profession\*`) with `UserProfession`/`Certificate` synced from Bitrix, **Banner** (home / job-search carousel banners built in the admin constructor — text, theme, illustration, rendered by `resources/css/banner.css` — or uploaded as a designer image; a link or built-in action; `/admin/banners`, see `.ai/docs/banners.md`), **Favorite**, **Review**, **Visit**/**AnalyticByClick** (analytics), **PlacementSurvey**, **FeedbackApplication**, **Setting**. Enum-typed values live in `app/Enums/`.

### Integrations

- **Telegram** (`defstudio/telegraph`): webhook `POST /telegraph/{token}/webhook` (registered by the package) → `app/Telegram/Handler.php`. New vacancies get status `ON_MODERATION` and are sent to `TelegramAdmin` chats with Accept/Reject buttons (Handler sets `ACTIVE`/`BLOCKED`); resumes are moderated the same way, in `TELEGRAM_RESUME_MODERATION_CHAT_ID` when set.
- **Monitoring bot**: incidents (`app/Services/Monitoring`, `/admin/incidents`) go to `TELEGRAM_ALERTS_CHAT_ID` with status buttons, reminders and a weekly digest; admin actions are logged to `admin_actions` (`/admin/audit-log`), browser JS errors arrive via `POST /monitoring/client-error`; the external uptime watcher lives in `tools/uptime-watcher/`. Details: `.ai/docs/monitoring.md`.
- **Bitrix CRM**: certificate sync commands, plus a lookup at registration (`UserService::getCertificates`, failures are swallowed).
- **SMSC** (SMS codes), **Gender API** (`app:fix-gender`), **Yandex Maps/Geocoder** (`YandexGeocoderService`, `VITE_YANDEX_MAPS_API_KEY`).

### Testing

- `tests/bootstrap.php` pins the test env (`DB_DATABASE=testing`, array cache/session, sync queue) into `$_SERVER`/`$_ENV` before boot. The `app` container injects `.env` as real environment variables, and without this pinning `RefreshDatabase` would wipe the dev database — do not remove it.
- `RefreshDatabase` is applied only to `tests/Feature` (via `tests/Pest.php`); Unit test classes that touch the DB must `use RefreshDatabase` themselves.
- HTTP/Inertia interactions go in `tests/Feature/{Auth,Console,Controllers}` (`assertInertia`), isolated class tests in `tests/Unit/{Controllers,Repositories,Services}`.
- Fixtures: `User::factory()->role(Roles::EMPLOYER)->create()` (upserts the `roles` row; users need `phone` and `role_id`), `Announcement::factory()`, and the `makeUser($roleId)` / `createUserResume()` helpers in `tests/Pest.php`. Fake external HTTP (Bitrix runs on registration) with `Http::fake()`.
- Functions declared in Pest test files are global: give helpers file-specific names, or the full run fails on redeclaration.
- JS tests live in `tests/js`; `vitest.config.js` is separate from `vite.config.js` (no laravel-vite-plugin) and declares the `@` alias itself.

Read also AGENTS.md

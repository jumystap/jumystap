# Module: Authentication & Verification

## Назначение
Регистрация/вход пользователей, восстановление пароля, верификация по телефону (SMS-коды),
токены Sanctum для API, админ-логин.

## Ключевые файлы
- Web auth: `AuthController`, `UserController` (login/register/logout в `routes/web.php`).
- Восстановление пароля: `/forgot_password`, `POST /restore_password` (`AuthController`).
- Верификация: `app/Http/Controllers/API/VerificationController.php`
  (`POST /api/send-verification-code`, `POST /api/verify-code`), модель `Code`, канал SMSC.
  Реквесты: `app/Http/Requests/API/User/SendCodeRequest.php`, `.../VerifyCodeRequest.php`.
- Админ: `app/Http/Controllers/Admin/AuthController.php` (`/admin/login`, `/admin/logout`).
- Реквесты: `Auth/LoginRequest`, `API/User/SendCodeRequest`, `API/User/VerifyCodeRequest`,
  `StoreUserRequest` (корень).
- Глобальный share: `HandleInertiaRequests` отдаёт `auth.user`.
- Страницы: `Pages/Login.jsx`, `Pages/Registration.jsx`, `Pages/ForgotPassword.jsx`,
  `Pages/Admin/AdminLogin.jsx`.

## Поведение
- Сессии — драйвер `database`, lifetime 525600 мин (~1 год).
- Sanctum — токен для `/api/user`.
- Коды верификации отправляются через SMSC (`config/services.php` → smsc).
- Заблокированные пользователи разлогиниваются (`BlockedUserLogout`).

## Тесты
`tests/Feature/Auth/*` (Registration, Authentication, PasswordReset, PasswordUpdate,
PasswordConfirmation, EmailVerification).

## TODO / уточнить
- Коды (`VerificationService`, 2026-12-13): код живёт 10 мин, 5 неверных попыток — сгорает,
  не больше 20 проверок в минуту с IP. Успешная проверка ставит `codes.verified_at` (код не удаляется).
  `POST /register` и `POST /restore_password` требуют `verificationCode`, подтверждённый не раньше
  30 мин назад для этого номера и типа (`register`/`forgot`), и гасят его. До этого код проверял
  только браузер: `/restore_password` менял пароль любого номера, `/register` принимал чужой номер.
- Отправка SMS: не больше 5 кодов на номер и тип в сутки, 10 в час и 20 в сутки с одного IP,
  `SMS_DAILY_LIMIT` (500) на весь сайт за сутки. Упор в лимит IP — инцидент `sms_ip_limit`,
  в общий потолок — критичный `sms_daily_limit` (коды перестают уходить всем).

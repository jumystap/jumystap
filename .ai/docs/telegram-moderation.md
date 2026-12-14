# Module: Telegram moderation

## Назначение
Модерация вакансий и уведомления админов через Telegram-бот (defstudio/telegraph).

## Ключевые файлы
- Хендлер: `app/Telegram/Handler.php`.
- Вебхук: `POST /telegraph/{token}/webhook` — маршрут пакета (`config/telegraph.php`). Старый
  `POST /telegram/webhook` вызывал несуществующий `Telegraph::handleWebhook()` и всегда отвечал 500;
  удалён 2026-12-11.
- Конфиг: `config/telegraph.php` (file/cache storage, webhook `/telegraph/{token}/webhook`).
- Модель: `TelegramAdmin` (chat_id, username зарегистрированных админов).

## Команды/коллбеки
- `/start` — регистрирует `TelegramAdmin` по chat_id + username.
- `/help` — заглушка.
- `accept` (callback с id+chat_id) — `Announcement` → `ACTIVE`, `published_at = now()`, лог + ответ.
- `reject` — `Announcement` → `BLOCKED`, лог + ответ.
- `acceptMorning` («Принять, выложить в 9:00») — вакансия остаётся ON_MODERATION с `publish_at` = ближайшие
  9:00, её выложит `app:announcements:publish-scheduled`. В отличие от accept/reject работает только по
  нажатию кнопки и только в чате модерации вакансий (первый `TelegramAdmin`), `chat_id` из `callback_data`
  не берёт; вакансию, которую уже приняли/отклонили, не трогает.
- Неизвестная команда — «Неизвестная команда».

## Поток
Новая вакансия → уведомление зарегистрированным `TelegramAdmin` → модератор жмёт accept/reject →
статус объявления меняется.

## Безопасность
- Обрабатывать только ожидаемые команды/коллбеки (уже реализовано). Webhook-токен — секрет.

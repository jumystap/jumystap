# Внешний сторож доступности jumystap.kz

Сам сайт не может сообщить, что он лёг целиком (упал сервер, nginx, PHP, БД при старте).
Эту команду ставят на **другой** Laravel-сайт; раз в минуту она открывает
`/up`, `/` и `/announcements` и пишет в Telegram:

- 🔴 «Сайт недоступен» — после двух неудач подряд (HTTP 4xx/5xx или нет ответа за 20 с);
  🟡 «Сайт отвечает медленно» — ответ дольше `slow_ms`. Редирект считается ответом;
- ✅ «Сайт снова доступен» — когда страница снова отвечает.

Пока состояние не меняется, повторов нет. Состояние лежит в кэше того сайта; если Telegram
не принял сообщение, оно повторится при следующей проверке.

## Установка на другом сайте

1. Скопировать `CheckJumystapCommand.php` в `app/Console/Commands/`.
2. В `config/services.php`:

   ```php
   'jumystap_watch' => [
       'url' => env('JUMYSTAP_WATCH_URL', 'https://jumystap.kz'),
       'bot_token' => env('JUMYSTAP_WATCH_BOT_TOKEN'),
       'chat_id' => env('JUMYSTAP_WATCH_CHAT_ID'),
       'slow_ms' => env('JUMYSTAP_WATCH_SLOW_MS', 5000),
   ],
   ```

3. В `.env`: токен бота (можно тот же, что у JUMYSTAP) и id чата алертов
   (тот же, что `TELEGRAM_ALERTS_CHAT_ID` на JUMYSTAP):

   ```
   JUMYSTAP_WATCH_BOT_TOKEN=
   JUMYSTAP_WATCH_CHAT_ID=
   ```

4. Расписание — Laravel 11, `routes/console.php`:

   ```php
   Schedule::command('jumystap:check')->everyMinute()->withoutOverlapping();
   ```

   Laravel 10 и старше — то же в `app/Console/Kernel.php::schedule()`.
   На сервере должен работать `schedule:run` (cron) или `schedule:work`.

Проверка вручную: `php artisan jumystap:check`.

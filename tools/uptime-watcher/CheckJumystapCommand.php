<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Внешняя проверка доступности JUMYSTAP. Ставится на ДРУГОЙ сервер: сам сайт
 * не может сообщить о своём падении. Шлёт в Telegram «упал» и «восстановился»,
 * без повторов, пока состояние не меняется.
 */
class CheckJumystapCommand extends Command
{
    protected $signature = 'jumystap:check';

    protected $description = 'Проверить, что jumystap.kz отвечает';

    public function handle(): int
    {
        $base = rtrim(config('services.jumystap_watch.url', 'https://jumystap.kz'), '/');
        $slowMs = (int) config('services.jumystap_watch.slow_ms', 5000);

        foreach (['/up', '/', '/announcements'] as $path) {
            $error = $this->probe($base.$path, $slowMs);
            $key = 'jumystap_watch:'.$path;
            // Две неудачи подряд, чтобы не будить людей из-за одного сбоя сети. Не Cache::increment:
            // database-кэш не создаёт отсутствующий ключ, и счётчик навсегда остался бы false.
            $fails = $error ? (int) Cache::get($key.':fails', 0) + 1 : 0;
            if ($error) {
                Cache::forever($key.':fails', $fails);
            }
            $wasDown = Cache::get($key.':down', false);

            if ($error && $fails >= 2 && ! $wasDown) {
                Cache::forever($key.':down', true);
                $this->notify("🔴 <b>Сайт недоступен</b>\n{$base}{$path}\n{$error}");
            } elseif (! $error) {
                Cache::forget($key.':fails');
                if ($wasDown) {
                    Cache::forget($key.':down');
                    $this->notify("✅ <b>Сайт снова доступен</b>\n{$base}{$path}");
                }
            }

            $this->line($path.': '.($error ?? 'ok'));
        }

        return self::SUCCESS;
    }

    private function probe(string $url, int $slowMs): ?string
    {
        try {
            $started = microtime(true);
            $response = Http::timeout(20)->withoutRedirecting()->get($url);
            $ms = (int) ((microtime(true) - $started) * 1000);
        } catch (Throwable $e) {
            return 'Нет ответа: '.$e->getMessage();
        }

        if (! $response->successful()) {
            return 'HTTP '.$response->status();
        }

        return $ms > $slowMs ? "Медленно: {$ms} мс" : null;
    }

    private function notify(string $html): void
    {
        $token = config('services.jumystap_watch.bot_token');
        $chatId = config('services.jumystap_watch.chat_id');

        if (! $token || ! $chatId) {
            $this->error('Не заданы JUMYSTAP_WATCH_BOT_TOKEN / JUMYSTAP_WATCH_CHAT_ID');

            return;
        }

        Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
        ]);
    }
}

<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use DefStudio\Telegraph\Models\TelegraphBot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Сообщения бота мониторинга в Telegram-группу ответственных (monitoring.alerts_chat_id).
 * Сбой Telegram не должен ронять запрос, в котором нашли проблему, — всё глушится в лог.
 */
class IncidentNotifier
{
    private const BOT_TOKEN_CACHE_KEY = 'monitoring:telegram-bot-token';

    public function notifyDetected(Incident $incident): bool
    {
        return $this->send($this->format($incident), $this->keyboard($incident));
    }

    public function notifyReminder(Incident $incident): bool
    {
        $since = $incident->first_seen_at->timezone(config('app.timezone'))->format('d.m.Y H:i');

        return $this->send("⏰ <b>Напоминание: не решено с {$since}</b>\n\n".$this->format($incident), $this->keyboard($incident));
    }

    public function notifyEscalated(Incident $incident): bool
    {
        return $this->send("⬆️ <b>Проблема стала серьёзнее</b>\n\n".$this->format($incident), $this->keyboard($incident));
    }

    public function notifyStatusChanged(Incident $incident): bool
    {
        $icon = $incident->status === IncidentStatus::RESOLVED ? '✅' : '🛠';

        return $this->send(
            "{$icon} Инцидент #{$incident->id} «".$this->escape($incident->title).'»: '
            .mb_strtolower($incident->status->label())
            .($incident->status_changed_by ? ' — '.$this->escape($incident->status_changed_by) : '')
        );
    }

    public function sendText(string $html): bool
    {
        return $this->send($html);
    }

    public function isConfigured(): bool
    {
        return filled(config('monitoring.alerts_chat_id'));
    }

    private function format(Incident $incident): string
    {
        $time = $incident->last_seen_at->timezone(config('app.timezone'))->format('d.m.Y H:i:s');
        $user = $incident->user_id
            ? $this->escape(($incident->user?->name ?? 'удалён').' (#'.$incident->user_id.')')
            : '—';

        $lines = [
            $incident->severity->icon().' <b>'.$incident->severity->label().'</b> · #'.$incident->id,
            '<b>'.$this->escape($incident->title).'</b>',
            '',
            '🕒 '.$time,
            '👤 Пользователь: '.$user,
            '📍 Раздел: '.$this->escape($incident->section ?? '—'),
        ];

        if ($incident->ip) {
            $lines[] = '🌐 IP: '.$this->escape($incident->ip);
        }

        if ($incident->description) {
            $lines[] = '📝 '.$this->escape(mb_strimwidth($incident->description, 0, 1500, '…'));
        }

        if ($incident->occurrences > 1) {
            $lines[] = '🔁 Повторов: '.$incident->occurrences;
        }

        $lines[] = 'Статус: '.$incident->status->label();

        return implode("\n", $lines);
    }

    private function keyboard(Incident $incident): ?Keyboard
    {
        if ($incident->status === IncidentStatus::RESOLVED) {
            return null;
        }

        $buttons = [];

        if ($incident->status === IncidentStatus::DETECTED) {
            $buttons[] = Button::make('🛠 В работу')->action('incidentProgress')->param('id', $incident->id);
        }

        $buttons[] = Button::make('✅ Устранено')->action('incidentResolve')->param('id', $incident->id);

        return Keyboard::make()->buttons($buttons);
    }

    private function send(string $html, ?Keyboard $keyboard = null): bool
    {
        $chatId = config('monitoring.alerts_chat_id');

        if (blank($chatId)) {
            Log::warning('Monitoring alert skipped: TELEGRAM_ALERTS_CHAT_ID is not configured.');

            return false;
        }

        try {
            $token = $this->botToken();

            if (! $token) {
                Log::error('Monitoring alert skipped: no Telegram bot token available.');

                return false;
            }

            // Адреса из описаний (ошибки браузера, URL) не должны разворачиваться в превью.
            $message = Telegraph::bot($token)->chat((string) $chatId)->message($html)->withoutPreview();

            if ($keyboard) {
                $message = $message->keyboard($keyboard);
            }

            $response = $message->send();
        } catch (Throwable $exception) {
            Log::error('Failed to send monitoring alert to Telegram.', ['exception' => $exception::class]);

            return false;
        }

        // Telegram отвечает отказом без исключения: неверный chat id, бота убрали из группы, лимит.
        if (! $response->telegraphOk()) {
            Log::error('Telegram rejected a monitoring alert.', [
                'status' => $response->status(),
                'description' => $response->json('description'),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Токен бота лежит в базе (telegraph_bots). Копия — зашифрованно в файловом кэше: тревога
     * «база недоступна» иначе не ушла бы как раз тогда, когда она нужнее всего.
     */
    private function botToken(): ?string
    {
        $cache = Cache::store('file');

        try {
            $token = TelegraphBot::query()->orderBy('id')->value('token');
        } catch (Throwable) {
            $token = null;
        }

        if ($token) {
            $cached = rescue(fn () => Crypt::decryptString((string) $cache->get(self::BOT_TOKEN_CACHE_KEY)), null, false);

            if ($cached !== $token) {
                $cache->forever(self::BOT_TOKEN_CACHE_KEY, Crypt::encryptString($token));
            }

            return $token;
        }

        return rescue(fn () => Crypt::decryptString((string) $cache->get(self::BOT_TOKEN_CACHE_KEY)), null, false);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

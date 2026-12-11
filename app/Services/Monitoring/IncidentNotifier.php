<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Сообщения бота мониторинга в Telegram-группу ответственных (monitoring.alerts_chat_id).
 * Сбой Telegram не должен ронять запрос, в котором нашли проблему, — всё глушится в лог.
 */
class IncidentNotifier
{
    public function notifyDetected(Incident $incident): bool
    {
        return $this->send($this->format($incident), $this->keyboard($incident));
    }

    public function notifyReminder(Incident $incident): bool
    {
        $since = $incident->first_seen_at->timezone(config('app.timezone'))->format('d.m.Y H:i');

        return $this->send("⏰ <b>Напоминание: не решено с {$since}</b>\n\n".$this->format($incident), $this->keyboard($incident));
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
            $message = Telegraph::chat((string) $chatId)->message($html);

            if ($keyboard) {
                $message = $message->keyboard($keyboard);
            }

            $message->send();

            return true;
        } catch (Throwable $exception) {
            Log::error('Failed to send monitoring alert to Telegram.', ['exception' => $exception::class]);

            return false;
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

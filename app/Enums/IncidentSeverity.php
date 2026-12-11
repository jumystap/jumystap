<?php

namespace App\Enums;

enum IncidentSeverity: string
{
    case CRITICAL = 'critical';
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';

    public function label(): string
    {
        return match ($this) {
            self::CRITICAL => 'Критическая',
            self::HIGH => 'Высокая',
            self::MEDIUM => 'Средняя',
            self::LOW => 'Низкая',
        };
    }

    /**
     * Чем выше, тем серьёзнее: по нему повышается важность открытого инцидента.
     */
    public function rank(): int
    {
        return match ($this) {
            self::CRITICAL => 4,
            self::HIGH => 3,
            self::MEDIUM => 2,
            self::LOW => 1,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CRITICAL => '🔴',
            self::HIGH => '🟠',
            self::MEDIUM => '🟡',
            self::LOW => '⚪️',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CRITICAL => 'badge-danger',
            self::HIGH => 'badge-warning',
            self::MEDIUM => 'badge-info',
            self::LOW => 'badge-secondary',
        };
    }

    /**
     * Через сколько минут напоминать о нерешённом инциденте; null — не напоминать
     * (низкая критичность попадает только в недельную сводку).
     */
    public function reminderMinutes(): ?int
    {
        return config('monitoring.reminder_minutes.'.$this->value);
    }
}

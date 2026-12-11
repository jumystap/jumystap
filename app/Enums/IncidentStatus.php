<?php

namespace App\Enums;

enum IncidentStatus: string
{
    case DETECTED = 'detected';
    case IN_PROGRESS = 'in_progress';
    case RESOLVED = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::DETECTED => 'Обнаружена',
            self::IN_PROGRESS => 'В работе',
            self::RESOLVED => 'Устранена',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DETECTED => 'badge-danger',
            self::IN_PROGRESS => 'badge-warning',
            self::RESOLVED => 'badge-success',
        };
    }
}

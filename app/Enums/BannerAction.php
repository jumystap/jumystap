<?php

namespace App\Enums;

/** Что происходит при нажатии на баннер. */
enum BannerAction: string
{
    case LINK = 'link';
    case APPLICATION = 'application';
    case FOUND_JOB = 'found_job';
    case SCAM = 'scam';

    public function label(): string
    {
        return match ($this) {
            self::LINK => 'Переход по ссылке',
            self::APPLICATION => 'Форма заявки на бесплатное обучение',
            self::FOUND_JOB => 'Опрос «Нашли работу?»',
            self::SCAM => 'Жалоба на мошенников',
        };
    }

    public static function labels(): array
    {
        return array_combine(
            array_map(fn (self $case) => $case->value, self::cases()),
            array_map(fn (self $case) => $case->label(), self::cases()),
        );
    }
}

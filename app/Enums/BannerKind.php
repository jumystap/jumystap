<?php

namespace App\Enums;

/** Как сделан баннер: собран в конструкторе админки или загружен готовой картинкой. */
enum BannerKind: string
{
    case CONSTRUCTOR = 'constructor';
    case IMAGE = 'image';

    public function label(): string
    {
        return match ($this) {
            self::CONSTRUCTOR => 'Конструктор',
            self::IMAGE => 'Готовая картинка',
        };
    }
}

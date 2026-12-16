<?php

namespace App\Enums;

/**
 * Цветовые темы баннера из конструктора — цвета прежних свёрстанных баннеров. CUSTOM — свои цвета
 * (banners.colors). Цвета отсюда же получает предпросмотр в админке.
 */
enum BannerTheme: string
{
    case ORANGE = 'orange';
    case LIGHT_GREEN = 'light_green';
    case LIGHT_ORANGE = 'light_orange';
    case LIGHT_BLUE = 'light_blue';
    case TELEGRAM = 'telegram';
    case NAVY = 'navy';
    case CUSTOM = 'custom';

    /** Ключи цветов — те же, что в banners.colors и в CSS-переменных баннера. */
    public const COLOR_KEYS = ['bg_from', 'bg_to', 'title', 'accent', 'text', 'button_bg', 'button_text'];

    public function label(): string
    {
        return match ($this) {
            self::ORANGE => 'Оранжевая (курсы)',
            self::LIGHT_GREEN => 'Светлая с зелёным (опрос «Нашли работу?»)',
            self::LIGHT_ORANGE => 'Светлая с оранжевым (опрос JOLTAP)',
            self::LIGHT_BLUE => 'Светлая с синим (фриланс)',
            self::TELEGRAM => 'Голубая (Telegram)',
            self::NAVY => 'Тёмно-синяя (мошенники)',
            self::CUSTOM => 'Свои цвета',
        };
    }

    /** @return array<string, string>|null null у CUSTOM — цвета берутся из баннера. */
    public function colors(): ?array
    {
        return match ($this) {
            self::ORANGE => ['bg_from' => '#fb923c', 'bg_to' => '#c2410c', 'title' => '#ffffff', 'accent' => '#fff7ed', 'text' => '#ffedd5', 'button_bg' => '#ffffff', 'button_text' => '#ea580c'],
            self::LIGHT_GREEN => ['bg_from' => '#ffffff', 'bg_to' => '#f0fdf4', 'title' => '#111827', 'accent' => '#16a34a', 'text' => '#475467', 'button_bg' => '#16a34a', 'button_text' => '#ffffff'],
            self::LIGHT_ORANGE => ['bg_from' => '#ffffff', 'bg_to' => '#fff7ed', 'title' => '#1f2937', 'accent' => '#f97316', 'text' => '#475467', 'button_bg' => '#f97316', 'button_text' => '#ffffff'],
            self::LIGHT_BLUE => ['bg_from' => '#ffffff', 'bg_to' => '#eff6ff', 'title' => '#3778e5', 'accent' => '#1d4ed8', 'text' => '#475467', 'button_bg' => '#3778e5', 'button_text' => '#ffffff'],
            self::TELEGRAM => ['bg_from' => '#2aabee', 'bg_to' => '#1c84b8', 'title' => '#ffffff', 'accent' => '#e0f2fe', 'text' => '#e0f2fe', 'button_bg' => '#ffffff', 'button_text' => '#1c84b8'],
            self::NAVY => ['bg_from' => '#102454', 'bg_to' => '#0a1d45', 'title' => '#ffffff', 'accent' => '#fca5a5', 'text' => '#d7e3ff', 'button_bg' => '#ef4444', 'button_text' => '#ffffff'],
            self::CUSTOM => null,
        };
    }

    public static function labels(): array
    {
        return array_combine(
            array_map(fn (self $case) => $case->value, self::cases()),
            array_map(fn (self $case) => $case->label(), self::cases()),
        );
    }

    /** Темы с цветами — для предпросмотра в админке. */
    public static function presets(): array
    {
        $presets = [];

        foreach (self::cases() as $case) {
            if ($case->colors()) {
                $presets[$case->value] = $case->colors();
            }
        }

        return $presets;
    }
}

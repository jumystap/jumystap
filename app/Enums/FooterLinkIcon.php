<?php

namespace App\Enums;

/** Иконка строки футера; для части иконок пустая ссылка берётся из «Контактов и соцсетей». */
enum FooterLinkIcon: string
{
    case TELEGRAM = 'telegram';
    case WHATSAPP = 'whatsapp';
    case INSTAGRAM = 'instagram';
    case YOUTUBE = 'youtube';
    case TIKTOK = 'tiktok';
    case FACEBOOK = 'facebook';
    case VK = 'vk';
    case WEBSITE = 'website';
    case PHONE = 'phone';
    case EMAIL = 'email';

    public function label(): string
    {
        return match ($this) {
            self::TELEGRAM => 'Telegram',
            self::WHATSAPP => 'WhatsApp',
            self::INSTAGRAM => 'Instagram',
            self::YOUTUBE => 'YouTube',
            self::TIKTOK => 'TikTok',
            self::FACEBOOK => 'Facebook',
            self::VK => 'ВКонтакте',
            self::WEBSITE => 'Сайт',
            self::PHONE => 'Телефон',
            self::EMAIL => 'Почта',
        };
    }

    /** Ключ в SiteContactsService::forFrontend(), откуда берётся ссылка, если её не указали. */
    public function contactKey(): ?string
    {
        return match ($this) {
            self::TELEGRAM => 'telegramUrl',
            self::WHATSAPP => 'whatsappHref',
            self::INSTAGRAM => 'instagramUrl',
            self::YOUTUBE => 'youtubeUrl',
            self::PHONE => 'phoneHref',
            self::EMAIL => 'email',
            default => null,
        };
    }

    public static function labels(): array
    {
        return array_combine(
            array_map(fn (self $case) => $case->value, self::cases()),
            array_map(fn (self $case) => $case->label(), self::cases()),
        );
    }

    /** Иконки, у которых ссылку можно не указывать. */
    public static function withContactFallback(): array
    {
        return array_values(array_map(
            fn (self $case) => $case->value,
            array_filter(self::cases(), fn (self $case) => $case->contactKey() !== null),
        ));
    }
}

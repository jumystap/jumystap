<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Контакты и соцсети сайта (футер, карточки поддержки, баннеры). Меняются в админке:
 * «Настройки» → «Контакты и соцсети». Пока поле не сохраняли, действует значение по умолчанию.
 */
class SiteContactsService
{
    public const DEFAULTS = [
        'telegram_url' => 'https://t.me/jumystapjobs',
        'instagram_url' => 'https://www.instagram.com/joltap.kz/',
        'youtube_url' => 'https://www.youtube.com/@JOLTAP',
        'support_phone' => '+7 707 221 31 31',
        'support_email' => 'janamumkindik@gmail.com',
    ];

    /** Готовый текст первого сообщения в WhatsApp поддержки. */
    public const WHATSAPP_GREETING = 'Здравствуйте, пишу с сайта JUMYSTAP';

    /** Одним ключом: prop нужен на каждой странице, а кэш на проде — в базе. */
    private const CACHE_KEY = 'site_contacts';

    /** Значения для формы в админке. */
    public function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function () {
                $values = [];

                foreach (self::DEFAULTS as $key => $default) {
                    $values[$key] = Setting::get('contacts.'.$key, $default);
                }

                return $values;
            });
        } catch (\Throwable) {
            // Кэш/БД недоступны — страница всё равно должна открыться с контактами по умолчанию.
            return self::DEFAULTS;
        }
    }

    public function update(array $values): void
    {
        foreach (array_keys(self::DEFAULTS) as $key) {
            Setting::set('contacts.'.$key, trim((string) $values[$key]));
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** Для фронта (общий prop contacts): ссылки уже собраны, чтобы не дублировать это в JSX. */
    public function forFrontend(): array
    {
        $values = $this->all();
        $digits = preg_replace('/\D+/', '', $values['support_phone']);

        return [
            'telegramUrl' => $values['telegram_url'],
            'instagramUrl' => $values['instagram_url'],
            'youtubeUrl' => $values['youtube_url'],
            'phone' => $values['support_phone'],
            'phoneHref' => 'tel:+'.$digits,
            'whatsappNumber' => $digits,
            'whatsappHref' => 'https://wa.me/'.$digits.'?text='.rawurlencode(self::WHATSAPP_GREETING),
            'email' => $values['support_email'],
        ];
    }
}

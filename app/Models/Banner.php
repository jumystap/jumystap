<?php

namespace App\Models;

use App\Enums\BannerAction;
use App\Enums\BannerKind;
use App\Enums\BannerTheme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasFactory;

    /** Загружаемые файлы: картинки готового баннера (телефон / компьютер × ru / kz) и иллюстрация конструктора. */
    public const IMAGE_FIELDS = ['image_mobile_ru', 'image_mobile_kz', 'image_desktop_ru', 'image_desktop_kz'];

    public const FILE_FIELDS = [...self::IMAGE_FIELDS, 'illustration'];

    protected $fillable = [
        'title',
        'kind',
        'headline_ru',
        'headline_kz',
        'text_ru',
        'text_kz',
        'button_ru',
        'button_kz',
        'theme',
        'colors',
        'illustration',
        'image_mobile_ru',
        'image_mobile_kz',
        'image_desktop_ru',
        'image_desktop_kz',
        'action',
        'url',
        'open_in_new_tab',
        'show_on_home',
        'show_on_announcements',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'kind' => BannerKind::class,
        'theme' => BannerTheme::class,
        'colors' => 'array',
        'action' => BannerAction::class,
        'open_in_new_tab' => 'boolean',
        'show_on_home' => 'boolean',
        'show_on_announcements' => 'boolean',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /** Цвета конструктора: из темы или свои (CUSTOM). */
    public function resolvedColors(): array
    {
        return $this->theme->colors() ?? array_merge(BannerTheme::ORANGE->colors(), $this->colors ?? []);
    }

    /** Включён и попадает в период показа (границы периода включительно). */
    public function scopeVisible(Builder $query): Builder
    {
        $now = now();

        return $query->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }
}

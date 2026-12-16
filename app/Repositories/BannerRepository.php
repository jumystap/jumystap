<?php

namespace App\Repositories;

use App\Models\Banner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class BannerRepository
{
    /** Страницы сайта, где показываются баннеры, и колонка-признак для каждой. */
    public const PLACEMENTS = [
        'home' => 'show_on_home',
        'announcements' => 'show_on_announcements',
    ];

    public function paginateForAdmin(): LengthAwarePaginator
    {
        return Banner::query()->orderBy('sort_order')->orderBy('id')->paginate(50);
    }

    public function visibleOn(string $placement): Collection
    {
        return Banner::query()
            ->visible()
            ->where(self::PLACEMENTS[$placement], true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}

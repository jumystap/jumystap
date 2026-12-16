<?php

namespace App\Repositories;

use App\Models\FooterLink;
use Illuminate\Support\Collection;

class FooterLinkRepository
{
    public function allForAdmin(): Collection
    {
        return FooterLink::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    public function active(): Collection
    {
        return FooterLink::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }
}

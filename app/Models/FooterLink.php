<?php

namespace App\Models;

use App\Enums\FooterLinkIcon;
use Illuminate\Database\Eloquent\Model;

class FooterLink extends Model
{
    protected $fillable = [
        'title_ru',
        'title_kz',
        'icon',
        'url',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'icon' => FooterLinkIcon::class,
        'is_active' => 'boolean',
    ];
}

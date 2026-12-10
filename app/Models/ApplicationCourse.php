<?php

namespace App\Models;

use App\Traits\Multilingual;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Курс, который можно выбрать в заявке на обучение (FeedbackModal). Не путать с Profession —
 * каталогом курсов с сертификатами на главной.
 */
class ApplicationCourse extends Model
{
    use HasFactory, Multilingual;

    protected $fillable = [
        'name_ru',
        'name_kz',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'announcement_requirements' => 'requirement',
        'announcement_responsibilities' => 'responsibility',
        'announcement_conditions' => 'condition',
    ];

    /**
     * Лимит блоков «Требования», «Обязанности», «Условия» поднят до 2500 символов
     * (Announcement::SECTION_MAX_LENGTH). Миграции создают эти колонки как longText, но на проде
     * они varchar(2000) NULL — схему меняли в обход миграций (проверено 2026-12-11 на дампе).
     * В строгом режиме MySQL текст длиннее 2000 символов падал бы там с «Data too long»,
     * а тесты этого не видят: их база собирается из миграций. Возвращаем longText; NULL оставлен,
     * чтобы ALTER не упал, если на проде есть такие строки (в дампе их нет). Длину проверяет
     * валидация, так что следующее изменение лимита миграции не потребует.
     */
    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->longText($column)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Обратно в состояние прода до миграции — varchar(2000). Если уже сохранены блоки длиннее
        // 2000 символов, MySQL откат не даст, и это правильно: иначе текст вакансий обрезался бы.
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->string($column, 2000)->nullable()->change();
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Контакты, что были вписаны в код до 2026-12-16 («Настройки» → «Контакты и соцсети»). */
    private const CONTACTS = [
        'contacts.telegram_url' => 'https://t.me/jumystapjobs',
        'contacts.instagram_url' => 'https://www.instagram.com/joltap.kz/',
        'contacts.youtube_url' => 'https://www.youtube.com/@JOLTAP',
        'contacts.support_phone' => '+7 707 221 31 31',
        'contacts.support_email' => 'janamumkindik@gmail.com',
    ];

    /**
     * Ссылки в футере сайта — список, который админ пополняет сам («Ссылки в футере»).
     * Сразу кладём четыре строки, что были вписаны в GuestLayout: футер после деплоя не меняется.
     * Ссылки пустые — берутся из «Настройки» → «Контакты и соцсети»; сами контакты тоже
     * записываем в settings, чтобы они лежали в базе, а не только значениями по умолчанию в коде.
     */
    public function up(): void
    {
        Schema::create('footer_links', function (Blueprint $table) {
            $table->id();
            $table->string('title_ru');
            $table->string('title_kz');
            $table->string('icon', 32);
            $table->string('url', 2048)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $rows = [
            ['Получайте вакансии в Telegram!', 'Хабарламаларды Telegram арқылы қабылдаңыз!', 'telegram'],
            ['Тех поддержка', 'Тех қолдау', 'whatsapp'],
            ['Instagram JOLTAP', 'Instagram JOLTAP', 'instagram'],
            ['Youtube канал', 'Youtube канал', 'youtube'],
        ];

        DB::table('footer_links')->insert(array_map(fn (array $row, int $index) => [
            'title_ru' => $row[0],
            'title_kz' => $row[1],
            'icon' => $row[2],
            'url' => null,
            'sort_order' => $index + 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $rows, array_keys($rows)));

        // insertOrIgnore: key уникальный — уже сохранённые в админке контакты не перезаписываем.
        DB::table('settings')->insertOrIgnore(array_map(fn (string $key, string $value) => [
            'key' => $key,
            'value' => $value,
            'created_at' => now(),
            'updated_at' => now(),
        ], array_keys(self::CONTACTS), self::CONTACTS));
    }

    public function down(): void
    {
        Schema::dropIfExists('footer_links');
        // Без строк сайт вернётся к тем же значениям по умолчанию из SiteContactsService.
        DB::table('settings')->whereIn('key', array_keys(self::CONTACTS))->delete();
    }
};

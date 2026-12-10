<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Курсы, которые можно выбрать в заявке на обучение (FeedbackModal). Раньше список был
     * зашит во фронтенд, теперь им управляет админка.
     *
     * Текущий список переносится здесь, а не сидером: при деплое entrypoint запускает только
     * migrate, и без данных модалка заявки осталась бы пустой до ручного запуска сидера.
     */
    public function up(): void
    {
        Schema::create('application_courses', function (Blueprint $table) {
            $table->id();
            $table->string('name_ru');
            $table->string('name_kz');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Порядок — как был в модалке; шаг 10, чтобы новый курс можно было вставить между.
        // Три курса скрыты по запросу от 2026-12-11: набор на них больше не ведётся.
        $courses = [
            ['Учет и налоги для ИП', 'ЖК үшін есеп және салықтар', true],
            ['Швея 3-го разряда', 'Тігінші, 3-ші разряд', true],
            ['Модельер-конструктор', 'Сәнгер-құрастырушы', true],
            ['Торговля на Kaspi-магазине', 'Kaspi дүкенінде сауда жасау', true],
            ['Ремонт обуви и изготовление ключей', 'Аяқ киім жөндеу және кілт жасау', false],
            ['Электрогазосварщик 3-го разряда', 'Электргазбен дәнекерлеуші, 3-ші разряд', true],
            ['Менеджер по продажам', 'Сату менеджері', true],
            ['Основы изготовления корпусной мебели', 'Корпустық жиһаз жасау негіздері', false],
            ['Пекарь', 'Наубайшы', true],
            ['Электромонтажник 2-го разряда', 'Электр монтаждаушы, 2-ші разряд', true],
            ['Бариста', 'Бариста', true],
            ['Специалист розничной торговли', 'Бөлшек сауда маманы', false],
            ['Коммерческая мобилография', 'Коммерция үшін мобилография', true],
        ];

        $now = now();

        DB::table('application_courses')->insert(array_map(
            fn (array $course, int $index) => [
                'name_ru' => $course[0],
                'name_kz' => $course[1],
                'sort_order' => ($index + 1) * 10,
                'is_active' => $course[2],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $courses,
            array_keys($courses)
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('application_courses');
    }
};

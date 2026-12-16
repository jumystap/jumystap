<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /** Папка загрузок баннеров на диске public — та же, куда пишет BannerService. */
    private const DIRECTORY = 'banners';

    /**
     * Стартовые баннеры — прежние свёрстанные, собранные в конструкторе (тексты из index.json).
     * Иллюстрации берутся из public/images/banner (облегчённые WebP ~600px) и копируются в хранилище —
     * дальше это обычные загрузки: их меняют и удаляют в админке. Порядок — как было на телефоне;
     * в «Найти работу» были курсы и опрос.
     */
    private const SEED = [
        [
            'title' => 'Бесплатные курсы JOLTAP', 'theme' => 'orange', 'illustration' => 'courses.webp',
            'action' => 'application', 'url' => null, 'open_in_new_tab' => false, 'show_on_announcements' => true,
            'ru' => ['Бесплатные курсы!', 'Пройди краткосрочное обучение с JOLTAP', 'Записаться сейчас'],
            'kz' => ['Тегін курстар!', 'JOLTAP қысқа мерзімді оқуынан өтіңіз', 'Қазір тіркеліңіз'],
        ],
        [
            'title' => 'Удалось найти работу? — опрос', 'theme' => 'light_green', 'illustration' => 'found-job.webp',
            'action' => 'found_job', 'url' => null, 'open_in_new_tab' => false, 'show_on_announcements' => true,
            'ru' => ['Удалось найти *работу?*', 'Расскажите, помог ли вам JUMYSTAP с поиском работы', 'Пройти опрос'],
            'kz' => ['Жұмыс таба *алдыңыз ба?*', 'JUMYSTAP жұмыс іздеуге көмектесті ме? Бізге айтып беріңіз.', 'Сауалнамадан өту'],
        ],
        [
            'title' => 'Что изменилось после обучения в JOLTAP — опрос', 'theme' => 'light_orange', 'illustration' => 'survey.webp',
            'action' => 'link', 'url' => 'https://docs.google.com/forms/d/e/1FAIpQLSdNzEEcIlvNpOGnpzEW6vVf_t5ALfsUS551rn3fGMyRbyCH-w/viewform',
            'open_in_new_tab' => true, 'show_on_announcements' => false,
            'ru' => ['Что изменилось *после обучения* в JOLTAP?', 'Помогите нам оценить результаты проекта', 'Пройдите опрос'],
            'kz' => ['JOLTAP-та *оқығаннан кейін* не өзгерді?', 'Жобаның тиімділігін бағалауға көмектесіңіз', 'Сауалнамадан өтіңіз'],
        ],
        [
            'title' => 'Нужен фрилансер?', 'theme' => 'light_blue', 'illustration' => 'freelance.webp',
            'action' => 'link', 'url' => '/announcements/create', 'open_in_new_tab' => false, 'show_on_announcements' => false,
            'ru' => ['Нужен фрилансер?', 'Разместите вакансию на JUMYSTAP и найдите специалиста для своего проекта', 'Подобрать исполнителя!'],
            'kz' => ['Фрилансер керек пе?', 'Вакансияңызды JUMYSTAP платформасында жариялап, жобаңызға маман табыңыз.', 'Орындаушыны табу!'],
        ],
        [
            'title' => 'Telegram-канал с вакансиями', 'theme' => 'telegram', 'illustration' => 'telegram-plane.svg',
            'action' => 'link', 'url' => 'https://t.me/jumystapjobs', 'open_in_new_tab' => true, 'show_on_announcements' => false,
            'ru' => ['Подписывайся на канал с вакансиями!', 'Свежие вакансии каждый день в Telegram', 'Перейти на канал'],
            'kz' => ['Вакансиялары бар арнаға жазылыңыз!', 'Күн сайын жаңа вакансиялар Telegram-да', 'Арнаға өту'],
        ],
        [
            // Номер не пишем в текст: он меняется в «Контактах», а окно жалобы показывает актуальный.
            'title' => 'Остерегайтесь мошенников', 'theme' => 'navy', 'illustration' => 'scam.webp',
            'action' => 'scam', 'url' => null, 'open_in_new_tab' => false, 'show_on_announcements' => false,
            'ru' => ['Остерегайтесь *мошенников!*', 'Сообщите нам о подозрительном работодателе', 'Сообщить'],
            'kz' => ['Алаяқтардан *сақ болыңыз!*', 'Күмәнді жұмыс беруші туралы бізге хабарлаңыз', 'Хабарлау'],
        ],
    ];

    /**
     * Баннеры главной и «Найти работу». Собираются в админке конструктором (заголовок, описание, кнопка,
     * тема, иллюстрация — сайт рисует их сам) или загружаются готовой картинкой от дизайнера.
     * Нажатие — ссылка или встроенное действие (форма заявки, опрос, жалоба).
     */
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('kind', 16)->default('constructor');

            // Конструктор. В заголовке *звёздочками* выделяется часть другим цветом.
            $table->string('headline_ru', 160)->nullable();
            $table->string('headline_kz', 160)->nullable();
            $table->string('text_ru', 300)->nullable();
            $table->string('text_kz', 300)->nullable();
            $table->string('button_ru', 60)->nullable();
            $table->string('button_kz', 60)->nullable();
            $table->string('theme', 32)->default('orange');
            $table->json('colors')->nullable();
            // Путь на диске public или «/images/…» — статичная картинка сайта.
            $table->string('illustration')->nullable();

            // Готовая картинка.
            $table->string('image_mobile_ru')->nullable();
            $table->string('image_mobile_kz')->nullable();
            $table->string('image_desktop_ru')->nullable();
            $table->string('image_desktop_kz')->nullable();

            $table->string('action', 32)->default('link');
            $table->string('url', 2048)->nullable();
            $table->boolean('open_in_new_tab')->default(false);
            $table->boolean('show_on_home')->default(true);
            $table->boolean('show_on_announcements')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            // nullable: на проде explicit_defaults_for_timestamp=OFF, NOT NULL без default не создастся.
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        DB::table('banners')->insert(array_map(fn (array $banner, int $index) => [
            'title' => $banner['title'],
            'kind' => 'constructor',
            'headline_ru' => $banner['ru'][0],
            'text_ru' => $banner['ru'][1],
            'button_ru' => $banner['ru'][2],
            'headline_kz' => $banner['kz'][0],
            'text_kz' => $banner['kz'][1],
            'button_kz' => $banner['kz'][2],
            'theme' => $banner['theme'],
            'illustration' => $this->copyIllustration($banner['illustration']),
            'action' => $banner['action'],
            'url' => $banner['url'],
            'open_in_new_tab' => $banner['open_in_new_tab'],
            'show_on_home' => true,
            'show_on_announcements' => $banner['show_on_announcements'],
            'sort_order' => $index + 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], self::SEED, array_keys(self::SEED)));
    }

    /** Копирует картинку из public/images/banner в хранилище; возвращает путь на диске public. */
    private function copyIllustration(string $file): string
    {
        $disk = Storage::disk('public');
        $path = self::DIRECTORY.'/'.$file;

        $disk->put($path, file_get_contents(public_path('images/banner/'.$file)));
        $this->giveToStorageOwner($disk->path(self::DIRECTORY), $disk->path($path));

        return $path;
    }

    /**
     * migrate на проде могут запустить от root — тогда созданная им папка banners/ закрыла бы
     * загрузку из админки (её пишет веб-сервер). Отдаём папку и файл владельцу storage/app/public.
     */
    private function giveToStorageOwner(string ...$paths): void
    {
        if (! function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            return;
        }

        $root = Storage::disk('public')->path('');
        $owner = fileowner($root);
        $group = filegroup($root);

        foreach ($paths as $path) {
            @chown($path, $owner);
            @chgrp($path, $group);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        // Стартовые иллюстрации; загруженные админом файлы остаются — их могли переиспользовать.
        Storage::disk('public')->delete(array_map(fn (array $banner) => self::DIRECTORY.'/'.$banner['illustration'], self::SEED));
    }
};

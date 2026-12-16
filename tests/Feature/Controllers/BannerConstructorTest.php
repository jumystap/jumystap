<?php

use App\Enums\BannerTheme;
use App\Enums\Roles;
use App\Models\Banner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

// Конструктор баннеров (/admin/banners, вид «Конструктор»): заголовок, описание, кнопка, тема,
// иллюстрация — сайт рисует баннер сам. Миграция заводит им прежние свёрстанные баннеры.

beforeEach(function () {
    Storage::fake('public');
});

function constructorAdmin(Roles $role = Roles::ADMIN): User
{
    return User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);
}

function constructorPayload(array $override = []): array
{
    return array_merge([
        'title' => 'Вакансии недели',
        'kind' => 'constructor',
        'headline_ru' => 'Лучшие *вакансии* недели',
        'headline_kz' => 'Аптаның *үздік* вакансиялары',
        'text_ru' => 'Подборка от JUMYSTAP',
        'text_kz' => '',
        'button_ru' => 'Смотреть',
        'button_kz' => '',
        'theme' => 'light_blue',
        'action' => 'link',
        'url' => '/announcements',
        'show_on_home' => '1',
        'show_on_announcements' => '0',
        'sort_order' => 10,
        'is_active' => '1',
    ], $override);
}

function constructorPageBanners(string $url = '/'): array
{
    $banners = [];
    test()->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$banners) {
        $banners = $page->toArray()['props']['banners'];
    });

    return $banners;
}

test('the migration brings the six former banners, built in the constructor', function () {
    $banners = constructorPageBanners();

    expect(array_column($banners, 'kind'))->toBe(array_fill(0, 6, 'constructor'))
        ->and(array_column($banners, 'action'))->toBe(['application', 'found_job', 'link', 'link', 'link', 'scam'])
        ->and($banners[1]['content']['ru'])->toBe(['headline' => 'Удалось найти *работу?*', 'text' => 'Расскажите, помог ли вам JUMYSTAP с поиском работы', 'button' => 'Пройти опрос'])
        ->and($banners[1]['content']['kz']['button'])->toBe('Сауалнамадан өту')
        ->and($banners[1]['colors'])->toBe(BannerTheme::LIGHT_GREEN->colors())
        ->and($banners[1]['illustration'])->toEndWith('/storage/banners/found-job.webp')
        ->and($banners[4])->toMatchArray(['url' => 'https://t.me/jumystapjobs', 'newTab' => true])
        ->and(array_column(constructorPageBanners('/announcements'), 'action'))->toBe(['application', 'found_job']);

    // Миграция скопировала иллюстрации из public/images/banner в хранилище (до Storage::fake в beforeEach).
    foreach (Banner::query()->pluck('illustration') as $path) {
        expect($path)->toStartWith('banners/')
            ->and(storage_path('app/public/'.$path))->toBeFile()
            ->and(file_get_contents(storage_path('app/public/'.$path)))->toBe(file_get_contents(public_path('images/banner/'.basename($path))));
    }
});

test('an admin builds a banner; empty Kazakh fields fall back to Russian', function () {
    $admin = constructorAdmin();
    $this->actingAs($admin)->get(route('admin.banners.create'))->assertOk()
        ->assertSee('banner-preview-mobile', false)->assertSee('Светлая с синим');

    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
        'illustration' => UploadedFile::fake()->image('art.png', 600, 600),
    ]))->assertRedirect(route('admin.banners.index'))->assertSessionHasNoErrors();

    $banner = Banner::query()->where('title', 'Вакансии недели')->sole();
    Storage::disk('public')->assertExists($banner->illustration);

    $payload = collect(constructorPageBanners())->firstWhere('id', $banner->id);
    expect($payload['content'])->toBe([
        'ru' => ['headline' => 'Лучшие *вакансии* недели', 'text' => 'Подборка от JUMYSTAP', 'button' => 'Смотреть'],
        'kz' => ['headline' => 'Аптаның *үздік* вакансиялары', 'text' => 'Подборка от JUMYSTAP', 'button' => 'Смотреть'],
    ])->and($payload['colors'])->toBe(BannerTheme::LIGHT_BLUE->colors())
        ->and($payload['illustration'])->toEndWith($banner->illustration);

    $this->actingAs($admin)->get(route('admin.banners.index'))->assertOk()->assertSee('jt-banner__accent', false)->assertSee('вакансии');
});

test('own colors are stored only for the custom theme and must be valid', function () {
    $admin = constructorAdmin();
    $colors = ['bg_from' => '#FFFFFF', 'bg_to' => '#eeeeee', 'title' => '#111111', 'accent' => '#ff0000', 'text' => '#333333', 'button_bg' => '#000000', 'button_text' => '#ffffff'];

    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload(['theme' => 'custom', 'colors' => $colors]))
        ->assertSessionHasNoErrors();
    $custom = Banner::query()->where('title', 'Вакансии недели')->sole();
    expect($custom->colors['bg_from'])->toBe('#ffffff')
        ->and($custom->resolvedColors()['accent'])->toBe('#ff0000');

    $this->actingAs($admin)->put(route('admin.banners.update', $custom), constructorPayload(['theme' => 'navy', 'colors' => $colors]))
        ->assertSessionHasNoErrors();
    expect($custom->fresh()->colors)->toBeNull();

    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload(['theme' => 'custom', 'colors' => ['bg_from' => 'red'] + $colors]))
        ->assertSessionHasErrors('colors.bg_from');
    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload(['theme' => 'custom', 'colors' => ['title' => ''] + $colors]))
        ->assertSessionHasErrors('colors.title');
});

test('the constructor needs a headline, not an image; SVG illustrations are refused', function (array $override, string $field) {
    $this->actingAs(constructorAdmin())->post(route('admin.banners.store'), constructorPayload($override))
        ->assertSessionHasErrors($field);

    expect(Banner::query()->where('title', 'Вакансии недели')->exists())->toBeFalse();
})->with([
    'no headline' => [['headline_ru' => ''], 'headline_ru'],
    'unknown theme' => [['theme' => 'pink'], 'theme'],
    'svg' => [['illustration' => UploadedFile::fake()->createWithContent('art.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], 'illustration'],
    'switching to image without one' => [['kind' => 'image'], 'image_mobile_ru'],
]);

test('uploads are scaled down and recompressed, small ones are not stretched', function () {
    $admin = constructorAdmin();

    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
        'illustration' => UploadedFile::fake()->image('huge.png', 3000, 1500),
    ]))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
        'title' => 'Маленькая', 'illustration' => UploadedFile::fake()->image('small.png', 300, 200),
    ]))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
        'title' => 'Картинка', 'kind' => 'image',
        'image_mobile_ru' => UploadedFile::fake()->image('phone.jpg', 2160, 1216),
        'image_desktop_ru' => UploadedFile::fake()->image('desktop.jpg', 3200, 1066),
    ]))->assertSessionHasNoErrors();

    $size = fn (string $path) => getimagesizefromstring(Storage::disk('public')->get($path));
    $huge = Banner::query()->where('title', 'Вакансии недели')->sole()->illustration;
    $small = Banner::query()->where('title', 'Маленькая')->sole()->illustration;
    $picture = Banner::query()->where('title', 'Картинка')->sole();

    expect(array_slice($size($huge), 0, 2))->toBe([800, 400])
        ->and(array_slice($size($small), 0, 2))->toBe([300, 200])
        ->and(array_slice($size($picture->image_mobile_ru), 0, 2))->toBe([1080, 608])
        ->and(array_slice($size($picture->image_desktop_ru), 0, 2))->toBe([1600, 533])
        ->and($huge)->toEndWith(function_exists('imagewebp') ? '.webp' : '.png')
        ->and($picture->image_mobile_ru)->toEndWith(function_exists('imagewebp') ? '.webp' : '.jpg');
});

test('an image the server cannot decode is kept as uploaded', function () {
    // Настоящий WebP 1×1: GD без WebP (Docker-образ) его не прочтёт — загрузка не должна падать.
    $webp = base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=');

    $this->actingAs(constructorAdmin())->post(route('admin.banners.store'), constructorPayload([
        'illustration' => UploadedFile::fake()->createWithContent('art.webp', $webp),
    ]))->assertSessionHasNoErrors()->assertRedirect(route('admin.banners.index'));

    $path = Banner::query()->where('title', 'Вакансии недели')->sole()->illustration;
    Storage::disk('public')->assertExists($path);
    expect($path)->toEndWith('.webp');
});

test('the stored extension comes from the content, never from the uploaded name', function () {
    // Настоящий UploadedFile, как при загрузке из браузера: тип он берёт по содержимому.
    $upload = function (string $name, string $content): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'banner');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    };
    $webp = base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $admin = constructorAdmin();

    // .php Laravel отклоняет сам (защита от PHP-загрузок в правилах image/mimes).
    $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
        'title' => 'php', 'illustration' => $upload('shell.php', $png),
    ]))->assertSessionHasErrors('illustration');

    // .html пропускает: WebP, который GD без WebP не прочтёт, уходит запасным путём «как есть» —
    // и не должен сохраниться страницей .html на нашем домене. PNG GD прочтёт и пересожмёт.
    foreach (['webp как html' => $webp, 'png как html' => $png] as $title => $content) {
        $this->actingAs($admin)->post(route('admin.banners.store'), constructorPayload([
            'title' => $title, 'illustration' => $upload('page.html', $content),
        ]))->assertSessionHasNoErrors();

        expect(Banner::query()->where('title', $title)->sole()->illustration)->toMatch('/\\.(webp|png|jpe?g)$/');
    }
});

test('replacing an uploaded illustration deletes the old file; the source images in public stay', function () {
    $admin = constructorAdmin();
    $seeded = Banner::query()->where('action', 'found_job')->sole();

    $this->actingAs($admin)->put(route('admin.banners.update', $seeded), constructorPayload([
        'title' => $seeded->title,
        'illustration' => UploadedFile::fake()->image('first.png'),
    ]))->assertSessionHasNoErrors();
    $first = $seeded->fresh()->illustration;
    expect(public_path('images/banner/found-job.webp'))->toBeFile();

    $this->actingAs($admin)->put(route('admin.banners.update', $seeded), constructorPayload([
        'title' => $seeded->title,
        'illustration' => UploadedFile::fake()->image('second.png'),
    ]))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($first);

    $this->actingAs($admin)->put(route('admin.banners.update', $seeded), constructorPayload([
        'title' => $seeded->title, 'remove_images' => ['illustration'],
    ]))->assertSessionHasNoErrors();
    expect($seeded->fresh()->illustration)->toBeNull();

    $scam = Banner::query()->where('action', 'scam')->sole();
    $this->actingAs($admin)->delete(route('admin.banners.destroy', $scam))->assertRedirect();
    expect(public_path('images/banner/scam.webp'))->toBeFile();
});

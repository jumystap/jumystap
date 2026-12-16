<?php

use App\Enums\BannerAction;
use App\Enums\Roles;
use App\Models\Banner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

// Баннеры из админки (/admin/banners), вид «Готовая картинка»: нажатие — ссылка или встроенное действие;
// показываются на главной и в «Найти работу». Конструктор — BannerConstructorTest.

beforeEach(function () {
    // С пустого списка: стартовые баннеры из миграции проверяет BannerConstructorTest.
    Banner::query()->delete();
    Storage::fake('public');
});

function bannerAdmin(Roles $role = Roles::ADMIN): User
{
    return User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);
}

function bannerImageFile(string $name = 'mobile.png'): UploadedFile
{
    return UploadedFile::fake()->image($name, 1080, 540);
}

function bannerPayload(array $override = []): array
{
    return array_merge([
        'title' => 'Подписывайтесь на канал',
        'kind' => 'image',
        'image_mobile_ru' => bannerImageFile(),
        'action' => BannerAction::LINK->value,
        'url' => 'https://t.me/jumystapjobs',
        'open_in_new_tab' => '1',
        'show_on_home' => '1',
        'show_on_announcements' => '0',
        'sort_order' => 0,
        'is_active' => '1',
    ], $override);
}

/** Баннер прямо в БД, с файлом на фейковом диске. */
function storedBanner(array $attributes = []): Banner
{
    $path = bannerImageFile()->store('banners', 'public');

    return Banner::query()->create(array_merge([
        'title' => 'Баннер',
        'kind' => 'image',
        'image_mobile_ru' => $path,
        'action' => BannerAction::LINK->value,
        'url' => '/announcements',
        'show_on_home' => true,
        'is_active' => true,
    ], $attributes));
}

function pageBanners(string $url): array
{
    $banners = [];
    test()->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$banners) {
        $banners = $page->toArray()['props']['banners'];
    });

    return $banners;
}

// --- Админка ---

test('an admin adds a banner with images, it is listed', function () {
    $admin = bannerAdmin();
    $this->actingAs($admin)->get(route('admin.banners.create'))->assertOk()->assertSee('1080 × 608');

    $this->actingAs($admin)->post(route('admin.banners.store'), bannerPayload([
        'image_desktop_ru' => bannerImageFile('desktop.png'),
    ]))->assertRedirect(route('admin.banners.index'))->assertSessionHasNoErrors();

    $banner = Banner::query()->sole();
    expect($banner->action)->toBe(BannerAction::LINK)
        ->and($banner->open_in_new_tab)->toBeTrue()
        ->and($banner->show_on_announcements)->toBeFalse()
        ->and($banner->image_mobile_kz)->toBeNull();
    Storage::disk('public')->assertExists([$banner->image_mobile_ru, $banner->image_desktop_ru]);

    $this->actingAs($admin)->get(route('admin.banners.index'))->assertOk()->assertSee('Подписывайтесь на канал');
    $this->actingAs($admin)->get(route('admin.banners.edit', $banner))->assertOk()->assertSee('Убрать эту картинку');
});

test('a built-in action needs no link and keeps none', function () {
    $this->actingAs(bannerAdmin())->post(route('admin.banners.store'), bannerPayload([
        'action' => BannerAction::FOUND_JOB->value,
        'url' => 'https://example.com',
    ]))->assertSessionHasNoErrors();

    expect(Banner::query()->sole())->url->toBeNull()->open_in_new_tab->toBeFalse();
});

test('the form rejects a missing phone image, a missing or unsafe link and a reversed period', function (array $override, string $field) {
    $this->actingAs(bannerAdmin())->post(route('admin.banners.store'), bannerPayload($override))
        ->assertSessionHasErrors($field);

    expect(Banner::query()->count())->toBe(0);
})->with([
    'no phone image' => [['image_mobile_ru' => null], 'image_mobile_ru'],
    'not an image' => [['image_mobile_ru' => UploadedFile::fake()->create('banner.pdf', 10, 'application/pdf')], 'image_mobile_ru'],
    'no link' => [['url' => ''], 'url'],
    'javascript link' => [['url' => 'javascript:alert(1)'], 'url'],
    'reversed period' => [['starts_at' => '2026-12-20T09:00', 'ends_at' => '2026-12-19T09:00'], 'ends_at'],
]);

test('moderators cannot manage banners', function () {
    $moderator = bannerAdmin(Roles::MODERATOR);
    $banner = storedBanner();

    $this->actingAs($moderator)->get(route('admin.banners.index'))->assertForbidden();
    $this->actingAs($moderator)->post(route('admin.banners.store'), bannerPayload())->assertForbidden();
    $this->actingAs($moderator)->delete(route('admin.banners.destroy', $banner))->assertForbidden();

    expect(Banner::query()->count())->toBe(1);
});

test('replacing an image deletes the old file, optional images can be removed, the main one cannot', function () {
    $banner = storedBanner([
        'image_mobile_kz' => bannerImageFile('kz.png')->store('banners', 'public'),
    ]);
    $oldMobile = $banner->image_mobile_ru;
    $oldKz = $banner->image_mobile_kz;

    $this->actingAs(bannerAdmin())->put(route('admin.banners.update', $banner), bannerPayload([
        'image_mobile_ru' => bannerImageFile('new.png'),
        'remove_images' => ['image_mobile_kz'],
    ]))->assertSessionHasNoErrors();

    $banner->refresh();
    expect($banner->image_mobile_ru)->not->toBe($oldMobile)
        ->and($banner->image_mobile_kz)->toBeNull();
    Storage::disk('public')->assertMissing([$oldMobile, $oldKz]);
    Storage::disk('public')->assertExists($banner->image_mobile_ru);

    $this->actingAs(bannerAdmin())->put(route('admin.banners.update', $banner), bannerPayload([
        'image_mobile_ru' => null,
        'remove_images' => ['image_mobile_ru'],
    ]))->assertSessionHasErrors('remove_images.0');
    expect($banner->fresh()->image_mobile_ru)->not->toBeNull();
});

test('deleting a banner deletes its files', function () {
    $banner = storedBanner();

    $this->actingAs(bannerAdmin())->delete(route('admin.banners.destroy', $banner))->assertRedirect();

    expect(Banner::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($banner->image_mobile_ru);
});

// --- Сайт ---

test('pages get only switched-on banners of their placement, within the period, in order', function () {
    $this->travelTo(now()->setTime(12, 0));
    $second = storedBanner(['title' => 'второй', 'sort_order' => 2]);
    $first = storedBanner(['title' => 'первый', 'sort_order' => 1, 'show_on_announcements' => true]);
    storedBanner(['title' => 'выключен', 'is_active' => false]);
    storedBanner(['title' => 'ещё не начался', 'starts_at' => now()->addHour()]);
    storedBanner(['title' => 'закончился', 'ends_at' => now()->subMinute()]);
    $lastDay = storedBanner(['title' => 'последний день', 'sort_order' => 3, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMinute()]);
    storedBanner(['title' => 'только поиск', 'sort_order' => 4, 'show_on_home' => false, 'show_on_announcements' => true]);

    expect(array_column(pageBanners('/'), 'id'))->toBe([$first->id, $second->id, $lastDay->id]);
    expect(array_column(pageBanners('/announcements'), 'title'))->toBe(['первый', 'только поиск']);
});

test('the Kazakh image falls back to Russian, no desktop image means no desktop banner', function () {
    $banner = storedBanner([
        'action' => BannerAction::SCAM->value,
        'url' => null,
        'image_desktop_ru' => bannerImageFile('desktop.png')->store('banners', 'public'),
    ]);
    $mobileOnly = storedBanner(['sort_order' => 5, 'open_in_new_tab' => true, 'url' => 'https://t.me/jumystapjobs']);

    [$scam, $link] = pageBanners('/');

    expect($scam)->toMatchArray(['id' => $banner->id, 'action' => 'scam', 'url' => null, 'newTab' => false])
        ->and($scam['mobile']['kz'])->toBe($scam['mobile']['ru'])
        ->and($scam['mobile']['ru'])->toEndWith($banner->image_mobile_ru)
        ->and($scam['desktop']['kz'])->toBe($scam['desktop']['ru'])
        ->and($link)->toMatchArray(['id' => $mobileOnly->id, 'url' => 'https://t.me/jumystapjobs', 'newTab' => true, 'desktop' => null]);
});

test('without banners the pages get an empty list and keep the built-in ones', function () {
    expect(pageBanners('/'))->toBe([])
        ->and(pageBanners('/announcements'))->toBe([]);
});

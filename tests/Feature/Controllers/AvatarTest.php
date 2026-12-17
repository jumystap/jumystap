<?php

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Фото профиля: «Удалить фото» в профиле и в админке, загрузка до 4 МБ с уменьшением на сервере,
// понятные ошибки (размер, формат, дата рождения) вместо общего «ошибка обновления профиля».

beforeEach(function () {
    Storage::fake('public');
});

function avatarUser(array $attributes = []): User
{
    $path = UploadedFile::fake()->image('old.jpg', 300, 300)->store('avatars', 'public');

    return User::factory()->role(Roles::EMPLOYEE)->create(array_merge([
        'image_url' => $path,
        'date_of_birth' => '1995-05-05',
    ], $attributes));
}

function profilePayload(User $user, array $override = []): array
{
    return array_merge([
        'role_id' => Roles::EMPLOYEE->value,
        'name' => $user->name,
        'email' => $user->email,
        'date_of_birth' => '1995-05-05',
    ], $override);
}

/** Настоящий UploadedFile, как из браузера: тип по содержимому. */
function realUpload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'avatar');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

test('a user deletes the profile photo: the file is removed, the default image stays', function () {
    $user = avatarUser();
    $old = $user->image_url;

    $this->actingAs($user)->from('/update')->delete(route('avatar.delete'))->assertRedirect('/update');

    expect($user->fresh()->image_url)->toBe(User::DEFAULT_AVATAR);
    Storage::disk('public')->assertMissing($old);
});

test('deleting without an own photo changes nothing', function (string $imageUrl) {
    Storage::disk('public')->put('avatars/default.png', 'png');
    $user = avatarUser(['image_url' => $imageUrl]);

    $this->actingAs($user)->delete(route('avatar.delete'))->assertRedirect();

    expect($user->fresh()->image_url)->toBe($imageUrl);
    Storage::disk('public')->assertExists('avatars/default.png');
})->with([User::DEFAULT_AVATAR, '', '0']);

test('the admin shows the delete button only for an own photo', function () {
    $admin = User::factory()->role(Roles::ADMIN)->create(['email' => fake()->unique()->safeEmail()]);

    $this->actingAs($admin)->get(route('admin.users.edit', avatarUser(['image_url' => User::DEFAULT_AVATAR])))
        ->assertOk()->assertDontSee('Удалить фото')->assertSee('Фото не загружено');
});

test('guests cannot delete a photo', function () {
    $this->delete(route('avatar.delete'))->assertRedirect('/login');
});

test('support deletes a user photo in the admin', function (Roles $role) {
    $user = avatarUser();
    $old = $user->image_url;
    $staff = User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);

    $this->actingAs($staff)->get(route('admin.users.edit', $user))->assertOk()->assertSee('Удалить фото');
    $this->actingAs($staff)->delete(route('admin.users.avatar.delete', $user))
        ->assertRedirect(route('admin.users.edit', $user));

    expect($user->fresh()->image_url)->toBe(User::DEFAULT_AVATAR);
    Storage::disk('public')->assertMissing($old);
})->with(['admin' => [Roles::ADMIN], 'moderator' => [Roles::MODERATOR]]);

test('a big photo is accepted, scaled down, and the old one removed after saving', function () {
    $user = avatarUser();
    $old = $user->image_url;

    $this->actingAs($user)->post('/update', profilePayload($user, [
        'avatar' => UploadedFile::fake()->image('phone.jpg', 3000, 2000)->size(3500),
    ]))->assertSessionHasNoErrors()->assertRedirect('/profile');

    $new = $user->fresh()->image_url;
    expect($new)->not->toBe($old)->toStartWith('avatars/')
        ->and(array_slice(getimagesizefromstring(Storage::disk('public')->get($new)), 0, 2))->toBe([800, 533]);
    Storage::disk('public')->assertMissing($old);
});

test('an uploaded photo is compressed to 50 KB', function () {
    // Шум почти не сжимается — худший случай для JPEG.
    $noise = imagecreatetruecolor(2400, 1800);
    for ($y = 0; $y < 1800; $y += 4) {
        for ($x = 0; $x < 2400; $x += 4) {
            imagefilledrectangle($noise, $x, $y, $x + 3, $y + 3, mt_rand(0, 0xFFFFFF));
        }
    }
    ob_start();
    imagejpeg($noise, null, 95);
    $user = avatarUser();

    $this->actingAs($user)->post('/update', profilePayload($user, ['avatar' => realUpload('noise.jpg', ob_get_clean())]))
        ->assertSessionHasNoErrors();

    $stored = Storage::disk('public')->get($user->fresh()->image_url);
    expect(strlen($stored))->toBeLessThanOrEqual(50 * 1024)
        ->and(getimagesizefromstring($stored)[0])->toBeLessThan(800)->toBeGreaterThanOrEqual(240);
});

test('a too big or wrong-format photo gets a clear message, in Russian and Kazakh', function (array $avatar, string $locale, string $message) {
    $user = avatarUser();
    // Язык ставится при загрузке приложения (AppServiceProvider), до запроса теста.
    app()->setLocale($locale);

    $this->actingAs($user)
        ->post('/update', profilePayload($user, $avatar))
        ->assertSessionHasErrors(['avatar' => $message]);

    expect($user->fresh()->image_url)->toBe($user->image_url);
})->with([
    'over 4 MB, ru' => [fn () => ['avatar' => UploadedFile::fake()->image('big.jpg')->size(5000)], 'ru', 'Фото больше 4 МБ — выберите поменьше.'],
    'over 4 MB, kk' => [fn () => ['avatar' => UploadedFile::fake()->image('big.jpg')->size(5000)], 'kk', 'Фото 4 МБ-тан үлкен — кішірек фото таңдаңыз.'],
    'not an image' => [fn () => ['avatar' => realUpload('photo.heic', 'not really an image')], 'ru', 'Загрузите фото в формате JPG или PNG (до 4 МБ).'],
]);

test('a photo the server cannot read is a clear error, not a generic one', function () {
    $user = avatarUser();
    // WebP 1×1: GD без WebP (Docker-образ) его не прочтёт.
    $webp = realUpload('photo.webp', base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA='));

    $response = $this->actingAs($user)->post('/update', profilePayload($user, ['avatar' => $webp]));

    if (function_exists('imagewebp')) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertSessionHasErrors(['avatar' => 'Загрузите фото в формате JPG или PNG (до 4 МБ).']);
        expect($user->fresh()->image_url)->toBe($user->image_url);
    }
});

test('a job seeker without a birth date is told to fill it in', function () {
    $user = avatarUser(['date_of_birth' => null]);

    $this->actingAs($user)->post('/update', profilePayload($user, ['date_of_birth' => '']))
        ->assertSessionHasErrors(['date_of_birth' => 'Укажите дату рождения.']);
    $this->actingAs($user)->post('/update', profilePayload($user, ['date_of_birth' => now()->subYears(10)->format('Y-m-d')]))
        ->assertSessionHasErrors(['date_of_birth' => 'Вам должно быть не меньше 16 лет.']);
});

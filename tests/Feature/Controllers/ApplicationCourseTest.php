<?php

use App\Enums\Roles;
use App\Models\ApplicationCourse;
use App\Models\User;

// Курсы в заявке на обучение (FeedbackModal): список ведётся в админке, отдаётся сайту из
// кэша и подгружается модалкой только при открытии.

function courseAdmin(): User
{
    return User::factory()->role(Roles::ADMIN)->create();
}

function onlyCourses(array ...$courses): void
{
    // Миграция переносит текущий список курсов — для изолированных проверок начинаем с нуля.
    ApplicationCourse::query()->delete();

    foreach ($courses as $attributes) {
        ApplicationCourse::factory()->create($attributes);
    }
}

test('the migration moves the current course list into the database', function () {
    expect(ApplicationCourse::query()->count())->toBe(13)
        ->and(ApplicationCourse::query()->where('is_active', true)->count())->toBe(10)
        ->and(ApplicationCourse::query()->orderBy('sort_order')->value('name_ru'))->toBe('Учет и налоги для ИП');

    // Скрыты по запросу: набор на эти курсы больше не ведётся.
    expect(ApplicationCourse::query()->where('is_active', false)->orderBy('sort_order')->pluck('name_ru')->all())
        ->toBe([
            'Ремонт обуви и изготовление ключей',
            'Основы изготовления корпусной мебели',
            'Специалист розничной торговли',
        ]);
});

test('guests get only active courses in admin order with both names', function () {
    onlyCourses(
        ['name_ru' => 'Бариста', 'name_kz' => 'Бариста kz', 'sort_order' => 20],
        ['name_ru' => 'Пекарь', 'name_kz' => 'Наубайшы', 'sort_order' => 10],
        ['name_ru' => 'Скрытый', 'name_kz' => 'Жасырын', 'sort_order' => 5, 'is_active' => false],
    );

    $this->getJson('/application-courses')
        ->assertOk()
        ->assertExactJson([
            ['id' => ApplicationCourse::where('name_ru', 'Пекарь')->value('id'), 'name_ru' => 'Пекарь', 'name_kz' => 'Наубайшы'],
            ['id' => ApplicationCourse::where('name_ru', 'Бариста')->value('id'), 'name_ru' => 'Бариста', 'name_kz' => 'Бариста kz'],
        ]);
});

test('the list is served from the cache until the admin resets it', function () {
    onlyCourses(['name_ru' => 'Бариста', 'name_kz' => 'Бариста']);
    $this->getJson('/application-courses')->assertJsonPath('0.name_ru', 'Бариста');

    // Правка мимо админки (например, прямо в базе) кэш не сбрасывает.
    ApplicationCourse::query()->update(['name_ru' => 'Бариста-кофевар']);
    $this->getJson('/application-courses')->assertJsonPath('0.name_ru', 'Бариста');

    $this->actingAs(courseAdmin())
        ->post('/admin/application-courses/cache/clear')
        ->assertRedirect('/admin/application-courses')
        ->assertSessionHas('success');

    $this->getJson('/application-courses')->assertJsonPath('0.name_ru', 'Бариста-кофевар');
});

test('adding a course in the admin shows it on the site at once', function () {
    onlyCourses(['name_ru' => 'Бариста', 'name_kz' => 'Бариста', 'sort_order' => 10]);
    $this->getJson('/application-courses')->assertJsonCount(1);

    $this->actingAs(courseAdmin())
        ->post('/admin/application-courses', [
            'name_ru' => 'Чат-боты для бизнеса',
            'name_kz' => 'Бизнеске арналған чат-боттар',
            'sort_order' => 20,
            'is_active' => '1',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin/application-courses');

    $this->getJson('/application-courses')
        ->assertJsonCount(2)
        ->assertJsonPath('1.name_ru', 'Чат-боты для бизнеса')
        ->assertJsonPath('1.name_kz', 'Бизнеске арналған чат-боттар');
});

test('switching a course off and on in the admin updates the site at once', function () {
    onlyCourses(['name_ru' => 'Бариста', 'name_kz' => 'Бариста'], ['name_ru' => 'Пекарь', 'name_kz' => 'Наубайшы']);
    $baker = ApplicationCourse::where('name_ru', 'Пекарь')->firstOrFail();
    $this->getJson('/application-courses')->assertJsonCount(2);

    $this->actingAs(courseAdmin())->post("/admin/application-courses/{$baker->id}/toggle")->assertRedirect();
    expect($baker->fresh()->is_active)->toBeFalse();
    $this->getJson('/application-courses')->assertJsonCount(1)->assertJsonMissing(['name_ru' => 'Пекарь']);

    $this->post("/admin/application-courses/{$baker->id}/toggle")->assertRedirect();
    expect($baker->fresh()->is_active)->toBeTrue();
    $this->getJson('/application-courses')->assertJsonCount(2);
});

test('editing a course in the admin updates the site at once', function () {
    onlyCourses(['name_ru' => 'Бариста', 'name_kz' => 'Бариста', 'sort_order' => 10]);
    $course = ApplicationCourse::query()->firstOrFail();
    $this->getJson('/application-courses')->assertJsonPath('0.name_ru', 'Бариста');

    $this->actingAs(courseAdmin())
        ->put("/admin/application-courses/{$course->id}", [
            'name_ru' => 'Бариста-кофевар',
            'name_kz' => 'Бариста-кофе',
            'sort_order' => 10,
            'is_active' => '1',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin/application-courses');

    $this->getJson('/application-courses')
        ->assertJsonPath('0.name_ru', 'Бариста-кофевар')
        ->assertJsonPath('0.name_kz', 'Бариста-кофе');
});

test('a course needs both names', function () {
    $this->actingAs(courseAdmin())
        ->from('/admin/application-courses/create')
        ->post('/admin/application-courses', ['name_ru' => '', 'name_kz' => ''])
        ->assertRedirect('/admin/application-courses/create')
        ->assertSessionHasErrors(['name_ru', 'name_kz']);

    expect(ApplicationCourse::query()->count())->toBe(13);
});

test('the admin pages render the list, the cache state and the forms', function () {
    $admin = courseAdmin();
    $course = ApplicationCourse::query()->where('name_ru', 'Бариста')->firstOrFail();

    $this->actingAs($admin)
        ->get('/admin/application-courses')
        ->assertOk()
        ->assertSee('Курсы в заявке')
        ->assertSee('Бариста')
        ->assertSee('Специалист розничной торговли')
        ->assertSee('Кэш: пуст', false);

    $this->get('/application-courses');
    $this->get('/admin/application-courses')->assertSee('Кэш: сохранён', false);

    $this->get('/admin/application-courses/create')->assertOk()->assertSee('Добавить курс');
    $this->get("/admin/application-courses/{$course->id}/edit")->assertOk()->assertSee('Бариста');
});

test('only staff can manage the courses', function () {
    $seeker = User::factory()->role(Roles::EMPLOYEE)->create();
    $course = ApplicationCourse::query()->where('is_active', true)->firstOrFail();

    $this->actingAs($seeker)->get('/admin/application-courses')->assertRedirect(route('admin.login'));
    $this->post("/admin/application-courses/{$course->id}/toggle")->assertRedirect(route('admin.login'));
    $this->post('/admin/application-courses/cache/clear')->assertRedirect(route('admin.login'));

    expect($course->fresh()->is_active)->toBeTrue();
});

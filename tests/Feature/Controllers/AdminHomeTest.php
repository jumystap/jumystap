<?php

use App\Enums\AnnouncementStatus;
use App\Enums\Roles;
use App\Models\Announcement;
use Illuminate\Support\Facades\DB;

function adminHomeCategory(int $id, string $name): int
{
    DB::table('specialization_categories')->insert(['id' => $id, 'name_ru' => $name, 'name_kz' => $name]);
    DB::table('specializations')->insert(['id' => $id, 'category_id' => $id, 'name_ru' => $name, 'name_kz' => $name]);

    return $id;
}

function adminHomeVacancy(int $specializationId, ?string $city, array $attributes = []): Announcement
{
    return Announcement::factory()->create(array_merge([
        'specialization_id' => $specializationId,
        'city' => $city,
        'salary_type' => 'undefined',
    ], $attributes));
}

function adminHomeData(array $search = []): array
{
    $data = test()->actingAs(makeUser(Roles::ADMIN->value))
        ->get(route('admin.index', $search ? ['search' => $search] : []))
        ->assertOk()
        ->viewData('data');

    return [
        'activeCount' => $data['activeAnnouncementsCount'],
        'cities' => collect($data['announcementsByCities'])->pluck('total', 'city_name')->map(fn ($total) => (int) $total)->all(),
        'categories' => collect($data['combinedData'])->keyBy('name')->all(),
    ];
}

beforeEach(function () {
    // Актобе удалён из справочника, но вакансии там есть — он всё равно должен показываться по названию.
    DB::table('cities')->insert([
        ['title' => 'Астана', 'order_id' => 0, 'deleted_at' => null],
        ['title' => 'Актобе', 'order_id' => null, 'deleted_at' => now()],
    ]);
});

test('admin home tables count only actual vacancies', function () {
    $sewing = adminHomeCategory(1, 'Швейное дело');
    $it = adminHomeCategory(20, 'IT');

    adminHomeVacancy($sewing, 'Астана');
    adminHomeVacancy($it, 'Актобе');
    adminHomeVacancy($sewing, 'Астана', ['status' => AnnouncementStatus::ARCHIVED]);
    adminHomeVacancy($sewing, 'Астана', ['status' => AnnouncementStatus::BLOCKED]);
    adminHomeVacancy($sewing, 'Астана', ['status' => AnnouncementStatus::ON_MODERATION]);
    adminHomeVacancy($sewing, 'Астана')->delete();
    $stale = adminHomeVacancy($sewing, 'Астана');
    DB::table('announcements')->where('id', $stale->id)->update(['updated_at' => now()->subMonths(7)]);

    $data = adminHomeData();

    expect($data['cities'])->toBe(['Актобе' => 1, 'Астана' => 1])
        ->and($data['activeCount'])->toBe(2)
        ->and($data['categories'])->toHaveKeys(['Швейное дело', 'IT'])
        ->and((int) $data['categories']['Швейное дело']['total'])->toBe(1)
        ->and((int) $data['categories']['IT']['total'])->toBe(1);
});

test('admin home city table puts remote and unknown cities into their own rows', function () {
    $sewing = adminHomeCategory(1, 'Швейное дело');

    adminHomeVacancy($sewing, 'Астана');
    adminHomeVacancy($sewing, 'Астана');
    adminHomeVacancy($sewing, null, ['work_time' => Announcement::REMOTE_WORK_TIME]);
    adminHomeVacancy($sewing, Announcement::REMOTE_CITY);
    adminHomeVacancy($sewing, 'Астана', ['work_time' => Announcement::REMOTE_WORK_TIME]);
    adminHomeVacancy($sewing, 'Аксу');
    adminHomeVacancy($sewing, 'Актобе');

    $data = adminHomeData();

    // Обычные города — по убыванию, при равенстве по алфавиту; итоговые строки — в конце.
    expect($data['cities'])->toBe([
        'Астана' => 2,
        'Актобе' => 1,
        'Удалённая работа' => 3,
        'Другие города' => 1,
    ])
        ->and(array_sum($data['cities']))->toBe($data['activeCount']);
});

test('admin home tables follow the date filter', function () {
    $sewing = adminHomeCategory(1, 'Швейное дело');

    adminHomeVacancy($sewing, 'Астана');
    $old = adminHomeVacancy($sewing, 'Астана');
    DB::table('announcements')->where('id', $old->id)->update(['created_at' => now()->subMonths(2)]);

    $data = adminHomeData(['start_date' => now()->subDays(3)->format('d.m.Y'), 'end_date' => now()->format('d.m.Y')]);

    expect($data['cities'])->toBe(['Астана' => 1])
        ->and($data['activeCount'])->toBe(1)
        ->and((int) $data['categories']['Швейное дело']['total'])->toBe(1);
});

test('admin home average salary covers exact, range, from and to salaries', function () {
    $sewing = adminHomeCategory(1, 'Швейное дело');
    $it = adminHomeCategory(2, 'IT');

    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'exact', 'cost' => 300000]);
    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'diapason', 'cost_min' => 100000, 'cost_max' => 200000]);
    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'min', 'cost_min' => 120000]);
    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'max', 'cost_max' => 90000]);
    // Не входят в среднюю: нулевая сумма и оплата за смену.
    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'exact', 'cost' => 0]);
    adminHomeVacancy($sewing, 'Астана', ['salary_type' => 'za_smenu', 'cost' => 20000]);
    adminHomeVacancy($it, 'Астана');

    $data = adminHomeData();

    // (300 000 + 150 000 + 120 000 + 90 000) / 4
    expect($data['categories']['Швейное дело']['average_salary'])->toBe('165 000')
        ->and($data['categories']['IT']['average_salary'])->toBe('—');
});

test('admin home category table orders equal counts by name', function () {
    $sewing = adminHomeCategory(1, 'Швейное дело');
    $it = adminHomeCategory(2, 'IT');
    $auto = adminHomeCategory(3, 'Автосервис');

    adminHomeVacancy($sewing, 'Астана');
    adminHomeVacancy($sewing, 'Астана');
    adminHomeVacancy($it, 'Астана');
    adminHomeVacancy($auto, 'Астана');

    expect(array_keys(adminHomeData()['categories']))->toBe(['Швейное дело', 'IT', 'Автосервис']);
});

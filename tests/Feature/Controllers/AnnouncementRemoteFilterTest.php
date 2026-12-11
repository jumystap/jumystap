<?php

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;

// Фильтр «Удаленно» в разделе «Найти работу» (/announcements?isRemote=1). Удалёнку форма
// вакансии задаёт графиком «Удаленная работа» или городом «Дистанционное» — нужны оба.

function remoteFilterIds(\Illuminate\Testing\TestResponse $response): array
{
    $ids = [];
    $response->assertInertia(function (\Inertia\Testing\AssertableInertia $page) use (&$ids) {
        $ids = collect($page->toArray()['props']['announcements']['data'])->pluck('id')->sort()->values()->all();
    });

    return $ids;
}

function remoteFilterVacancies(): array
{
    return [
        'office' => Announcement::factory()->create(['city' => 'Астана', 'work_time' => 'Полный день']),
        'remote_schedule' => Announcement::factory()->create(['city' => null, 'work_time' => Announcement::REMOTE_WORK_TIME]),
        'remote_city' => Announcement::factory()->create(['city' => Announcement::REMOTE_CITY, 'work_time' => 'Гибкий график']),
        'remote_on_moderation' => Announcement::factory()->status(AnnouncementStatus::ON_MODERATION)
            ->create(['city' => null, 'work_time' => Announcement::REMOTE_WORK_TIME]),
    ];
}

test('the remote filter shows vacancies with a remote schedule or the remote city', function (string $value) {
    $vacancies = remoteFilterVacancies();

    $ids = remoteFilterIds($this->get("/announcements?isRemote={$value}")->assertOk());

    expect($ids)->toBe(collect([$vacancies['remote_schedule']->id, $vacancies['remote_city']->id])->sort()->values()->all());
})->with(['1', 'true']);

test('without the remote filter office and remote vacancies are listed together', function (string $query) {
    $vacancies = remoteFilterVacancies();

    $ids = remoteFilterIds($this->get("/announcements{$query}")->assertOk());

    expect($ids)->toBe(collect([
        $vacancies['office']->id,
        $vacancies['remote_schedule']->id,
        $vacancies['remote_city']->id,
    ])->sort()->values()->all());
})->with(['no parameter' => '', 'switched off' => '?isRemote=0']);

test('the remote filter combines with other filters', function () {
    $remoteWithoutExperience = Announcement::factory()->create([
        'work_time' => Announcement::REMOTE_WORK_TIME, 'experience' => 'Без опыта работы',
    ]);
    Announcement::factory()->create(['work_time' => Announcement::REMOTE_WORK_TIME, 'experience' => 'От 1 года до 3 лет']);
    Announcement::factory()->create(['city' => 'Астана', 'work_time' => 'Полный день', 'experience' => 'Без опыта работы']);

    $ids = remoteFilterIds($this->get('/announcements?isRemote=1&noExperience=1')->assertOk());

    expect($ids)->toBe([$remoteWithoutExperience->id]);
});

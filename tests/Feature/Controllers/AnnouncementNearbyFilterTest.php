<?php

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\AnnouncementAdress;
use App\Models\Visit;
use Inertia\Testing\AssertableInertia;

// «Работа рядом» в разделе «Найти работу»: /announcements?lat=..&lng=..&radius=.. — вакансии с адресом
// в радиусе, по расстоянию, с меткой «1,2 км» и точками для карты.

const NEARBY_LAT = 51.1282;
const NEARBY_LNG = 71.4307;

/** Вакансия с адресом в $km км к северу от точки поиска (1° широты ≈ 111 км). */
function nearbyVacancy(?float $km, array $attributes = []): Announcement
{
    $vacancy = Announcement::factory()->create(array_merge(['city' => 'Астана'], $attributes));

    AnnouncementAdress::query()->create([
        'announcement_id' => $vacancy->id,
        'adress' => $km === null ? 'Адрес при собеседовании' : "в {$km} км",
        'latitude' => $km === null ? null : NEARBY_LAT + $km / 111.2,
        'longitude' => $km === null ? null : NEARBY_LNG,
    ]);

    return $vacancy;
}

function nearbyPage(string $query): array
{
    $props = [];
    test()->get('/announcements?'.$query)->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    return $props;
}

function nearbyQuery(int $radius = 5): string
{
    return http_build_query(['lat' => NEARBY_LAT, 'lng' => NEARBY_LNG, 'radius' => $radius]);
}

test('only vacancies with an address within the radius are listed, nearest first', function () {
    $mid = nearbyVacancy(4);
    $near = nearbyVacancy(0.5);
    nearbyVacancy(20);
    nearbyVacancy(null);
    nearbyVacancy(0.3, ['status' => AnnouncementStatus::ARCHIVED->value]);

    $items = nearbyPage(nearbyQuery())['announcements']['data'];

    expect(array_column($items, 'id'))->toBe([$near->id, $mid->id])
        ->and($items[0]['distance'])->toEqualWithDelta(0.5, 0.01)
        ->and($items[1]['distance'])->toEqualWithDelta(4, 0.01);
});

test('the distance is to the nearest of several addresses, and the vacancy is listed once', function () {
    $vacancy = nearbyVacancy(3);
    AnnouncementAdress::query()->create([
        'announcement_id' => $vacancy->id, 'adress' => 'филиал рядом',
        'latitude' => NEARBY_LAT + 1 / 111.2, 'longitude' => NEARBY_LNG,
    ]);

    $props = nearbyPage(nearbyQuery());

    expect($props['announcements']['data'])->toHaveCount(1)
        ->and($props['announcements']['data'][0]['distance'])->toEqualWithDelta(1, 0.01)
        ->and($props['nearbyPoints'])->toHaveCount(2);
});

test('the radius narrows the search and an unknown radius falls back to 5 km', function () {
    $near = nearbyVacancy(0.5);
    $mid = nearbyVacancy(4);
    $far = nearbyVacancy(20);

    expect(array_column(nearbyPage(nearbyQuery(1))['announcements']['data'], 'id'))->toBe([$near->id])
        ->and(array_column(nearbyPage(nearbyQuery(25))['announcements']['data'], 'id'))->toBe([$near->id, $mid->id, $far->id])
        ->and(array_column(nearbyPage(nearbyQuery(7))['announcements']['data'], 'id'))->toBe([$near->id, $mid->id]);
});

test('map points carry the vacancy, its address and coordinates and respect other filters', function () {
    $vacancy = nearbyVacancy(2, ['experience' => 'Без опыта работы']);
    nearbyVacancy(1, ['experience' => 'От 1 года до 3 лет']);

    $points = nearbyPage(nearbyQuery().'&noExperience=1')['nearbyPoints'];

    expect($points)->toHaveCount(1)
        ->and($points[0])->toMatchArray(['id' => $vacancy->id, 'title' => $vacancy->title, 'adress' => 'в 2 км'])
        ->and($points[0]['latitude'])->toEqualWithDelta(NEARBY_LAT + 2 / 111.2, 0.0001);
});

test('when map points are capped, the nearest ones are kept, nearest first', function () {
    nearbyVacancy(4);
    $near = nearbyVacancy(0.5);
    $mid = nearbyVacancy(2);

    $points = app(\App\Repositories\AnnouncementRepository::class)->getNearbyPoints(
        ['lat' => NEARBY_LAT, 'lng' => NEARBY_LNG, 'radius' => 5],
        2,
    );

    expect(array_column($points, 'id'))->toBe([$near->id, $mid->id]);
});

test('an explicit salary sort wins over the distance', function () {
    $nearCheap = nearbyVacancy(0.5, ['salary_type' => 'exact', 'cost' => 100000]);
    $farRich = nearbyVacancy(4, ['salary_type' => 'exact', 'cost' => 900000]);

    $ids = array_column(nearbyPage(nearbyQuery().'&sort=salary_high')['announcements']['data'], 'id');

    expect($ids)->toBe([$farRich->id, $nearCheap->id]);
});

test('without a point the list is unchanged: no distance, no map points', function (string $query) {
    nearbyVacancy(0.5);
    nearbyVacancy(null);

    $props = nearbyPage($query);

    expect($props['announcements']['data'])->toHaveCount(2)
        ->and($props['announcements']['data'][0])->not->toHaveKey('distance')
        ->and($props['nearbyPoints'])->toBe([])
        ->and($props['nearbyRadii'])->toBe(['radii' => [1, 3, 5, 10, 25], 'default' => 5]);
})->with(['', 'lat=abc&lng=71.43', 'lat=951&lng=71.43', 'lng=71.43']);

test('the visit log does not keep the searched point', function () {
    $this->get('/announcements?'.nearbyQuery().'&noExperience=1')->assertOk();

    $url = Visit::query()->latest('id')->value('url');
    expect($url)->toContain('noExperience=1')
        ->and($url)->toContain('radius=5')
        ->not->toContain('lat=')
        ->not->toContain('lng=');
});

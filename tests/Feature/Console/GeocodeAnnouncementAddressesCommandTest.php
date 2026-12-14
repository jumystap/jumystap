<?php

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\AnnouncementAdress;
use Illuminate\Support\Facades\Http;

// app:announcement-addresses:geocode — координаты для адресов вакансий, созданных до того, как
// точка на карте стала обязательной; без них вакансия не попадает в фильтр «Работа рядом».

function geocodedObject(string $text, string $kind = 'house', string $pos = '71.4 51.1'): array
{
    return ['GeoObject' => [
        'metaDataProperty' => ['GeocoderMetaData' => [
            'text' => $text,
            'kind' => $kind,
            'Address' => ['Components' => [['kind' => 'country', 'name' => 'Казахстан']]],
        ]],
        'Point' => ['pos' => $pos],
    ]];
}

/** Ответ геокодера по тексту запроса: адрес вакансии → найденный объект. */
function fakeGeocoderByAddress(array $answers): void
{
    config(['services.yandex_maps.key' => 'test-key']);
    Http::fake(function ($request) use ($answers) {
        foreach ($answers as $needle => $object) {
            if (str_contains($request['geocode'], $needle)) {
                return Http::response(['response' => ['GeoObjectCollection' => ['featureMember' => $object ? [$object] : []]]]);
            }
        }

        return Http::response(['response' => ['GeoObjectCollection' => ['featureMember' => []]]]);
    });
}

function addressOf(array $vacancy, string $adress): AnnouncementAdress
{
    return AnnouncementAdress::query()->create([
        'announcement_id' => Announcement::factory()->create(array_merge(['city' => 'Астана'], $vacancy))->id,
        'adress' => $adress,
    ]);
}

test('precise addresses get a point, vague, foreign-city and unfound ones are skipped', function () {
    $house = addressOf([], 'Анет баба 9/2');
    $vague = addressOf([], 'Подберем ближайший филиал');
    $otherCity = addressOf([], 'Абая 1');
    $unknown = addressOf([], 'нет такого');
    $noWorkTime = addressOf(['work_time' => null], 'Сыганак 17');

    fakeGeocoderByAddress([
        'Анет баба' => geocodedObject('Казахстан, Астана, улица Анет баба, 9/2', 'house', '71.383573 51.13742'),
        'филиал' => geocodedObject('Казахстан', 'province'),
        'Абая' => geocodedObject('Казахстан, Алматы, проспект Абая, 1'),
        'нет такого' => null,
        'Сыганак' => geocodedObject('Казахстан, Астана, улица Сыганак, 17', 'house', '71.390688 51.130343'),
    ]);

    $this->artisan('app:announcement-addresses:geocode')
        ->expectsOutputToContain('Located: 2 of 5')
        ->assertSuccessful();

    expect($house->fresh()->latitude)->toEqualWithDelta(51.13742, 0.000001)
        ->and($house->fresh()->longitude)->toEqualWithDelta(71.383573, 0.000001)
        ->and($noWorkTime->fresh()->latitude)->not->toBeNull()
        ->and($vague->fresh()->latitude)->toBeNull()
        ->and($otherCity->fresh()->latitude)->toBeNull()
        ->and($unknown->fresh()->latitude)->toBeNull();
});

test('remote, inactive and already located addresses are not sent to the geocoder', function () {
    addressOf(['city' => Announcement::REMOTE_CITY], 'дома');
    addressOf(['work_time' => Announcement::REMOTE_WORK_TIME], 'дома');
    addressOf(['status' => AnnouncementStatus::ARCHIVED->value], 'Анет баба 9');
    AnnouncementAdress::query()->create([
        'announcement_id' => Announcement::factory()->create(['city' => 'Астана'])->id,
        'adress' => 'Толе би 48', 'latitude' => 51.13, 'longitude' => 71.39,
    ]);
    fakeGeocoderByAddress([]);

    $this->artisan('app:announcement-addresses:geocode')
        ->expectsOutputToContain('Nothing to geocode.')
        ->assertSuccessful();

    Http::assertNothingSent();
});

test('a dry run saves nothing', function () {
    $house = addressOf([], 'Анет баба 9/2');
    fakeGeocoderByAddress(['Анет баба' => geocodedObject('Казахстан, Астана, улица Анет баба, 9/2')]);

    $this->artisan('app:announcement-addresses:geocode --dry-run')
        ->expectsOutputToContain('dry run, nothing saved')
        ->assertSuccessful();

    expect($house->fresh()->latitude)->toBeNull()
        ->and($house->fresh()->geocode_attempted_at)->toBeNull();
});

test('every address is tried once: skipped ones are not sent again on the next run', function () {
    $house = addressOf([], 'Анет баба 9/2');
    $vague = addressOf([], 'Адрес при собеседовании');
    fakeGeocoderByAddress([
        'Анет баба' => geocodedObject('Казахстан, Астана, улица Анет баба, 9/2'),
        'собеседовании' => geocodedObject('Казахстан', 'province'),
    ]);

    $this->artisan('app:announcement-addresses:geocode')->assertSuccessful();

    expect($house->fresh()->geocode_attempted_at)->not->toBeNull()
        ->and($vague->fresh()->geocode_attempted_at)->not->toBeNull()
        ->and($vague->fresh()->latitude)->toBeNull();
    Http::assertSentCount(2);

    $this->artisan('app:announcement-addresses:geocode')
        ->expectsOutputToContain('Nothing to geocode.')
        ->assertSuccessful();
    Http::assertSentCount(2);
});

test('a run takes at most --limit addresses, the rest wait for the next run', function () {
    foreach (range(1, 3) as $house) {
        addressOf([], "Анет баба {$house}");
    }
    fakeGeocoderByAddress(['Анет баба' => geocodedObject('Казахстан, Астана, улица Анет баба, 1')]);

    $this->artisan('app:announcement-addresses:geocode --limit=2')
        ->expectsOutputToContain('Located: 2 of 2')
        ->assertSuccessful();
    $this->artisan('app:announcement-addresses:geocode --limit=2')
        ->expectsOutputToContain('Located: 1 of 1')
        ->assertSuccessful();

    expect(AnnouncementAdress::query()->whereNull('latitude')->count())->toBe(0);
});

test('a vacancy back from the archive gets its address tried', function () {
    $address = addressOf(['status' => AnnouncementStatus::ARCHIVED->value], 'Анет баба 9/2');
    fakeGeocoderByAddress(['Анет баба' => geocodedObject('Казахстан, Астана, улица Анет баба, 9/2')]);

    $this->artisan('app:announcement-addresses:geocode')->expectsOutputToContain('Nothing to geocode.');

    Announcement::query()->whereKey($address->announcement_id)->update(['status' => AnnouncementStatus::ACTIVE->value]);
    $this->artisan('app:announcement-addresses:geocode')->expectsOutputToContain('Located: 1 of 1');

    expect($address->fresh()->latitude)->not->toBeNull();
});

test('when the geocoder refuses, it stops and the unanswered address waits for the next run', function () {
    $first = addressOf([], 'Анет баба 9/2');
    $second = addressOf([], 'Сыганак 17');
    config(['services.yandex_maps.key' => 'test-key']);
    Http::fakeSequence()
        ->push(['response' => ['GeoObjectCollection' => ['featureMember' => [geocodedObject('Казахстан, Астана, улица Анет баба, 9/2')]]]])
        ->push('limit', 429);

    $this->artisan('app:announcement-addresses:geocode')
        ->expectsOutputToContain('next run')
        ->assertFailed();

    expect($first->fresh()->latitude)->not->toBeNull()
        ->and($second->fresh()->geocode_attempted_at)->toBeNull();
});

test('a geocoder refusal raises a monitoring incident, the next good run resolves it', function () {
    \DefStudio\Telegraph\Models\TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    \DefStudio\Telegraph\Facades\Telegraph::fake();
    $address = addressOf([], 'Анет баба 9/2');
    config(['services.yandex_maps.key' => 'test-key']);
    Http::fakeSequence()
        ->push('limit', 429)
        ->push(['response' => ['GeoObjectCollection' => ['featureMember' => [geocodedObject('Казахстан, Астана, улица Анет баба, 9/2')]]]]);

    $this->artisan('app:announcement-addresses:geocode')->assertFailed();

    $incident = \App\Models\Incident::query()->where('type', 'geocoder_unavailable')->sole();
    expect($incident->status)->toBe(\App\Enums\IncidentStatus::DETECTED);
    \DefStudio\Telegraph\Facades\Telegraph::assertSent('Геокодер Яндекса не отвечает', exact: false);

    $this->artisan('app:announcement-addresses:geocode')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(\App\Enums\IncidentStatus::RESOLVED)
        ->and($address->fresh()->latitude)->not->toBeNull();
});

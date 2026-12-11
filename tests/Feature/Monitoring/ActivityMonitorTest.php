<?php

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Models\User;
use App\Models\Visit;
use App\Services\AdService;
use App\Services\AnnouncementService;
use App\Services\Monitoring\ActivityMonitor;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

// Второй этап бота: активность пользователей, медленные ответы, разделы, ошибки JS, лимиты.

beforeEach(function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    Telegraph::fake();
});

function activityIncidents(string $type)
{
    return Incident::query()->where('type', $type)->get();
}

function recordActivityVisits(int $count, ?int $userId, string $ip, string $url = 'https://jumystap.test/announcement/5'): void
{
    for ($i = 0; $i < $count; $i++) {
        Visit::query()->create(['user_id' => $userId, 'url' => $url, 'ip_address' => $ip, 'device_type' => 'desktop']);
    }
}

function sendClientError(array $override = [], string $ip = '198.51.100.20')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/monitoring/client-error', array_merge([
        'type' => 'error',
        'message' => 'Cannot read properties of undefined (reading "map")',
        'source' => 'https://jumystap.test/build/assets/app-1.js?v=2',
        'line' => 12,
        'url' => 'https://jumystap.test/announcements?page=2',
    ], $override));
}

// --- Активность ---

test('a user with too many requests since the last check is flagged with what they opened', function () {
    config()->set('monitoring.activity.user_requests', 5);
    $busy = User::factory()->create();
    $calm = User::factory()->create();
    $monitor = app(ActivityMonitor::class);

    // Первая проверка только запоминает, откуда считать.
    recordActivityVisits(10, $busy->id, '198.51.100.1');
    expect($monitor->checkActivity())->toBe(0);

    recordActivityVisits(6, $busy->id, '198.51.100.1');
    recordActivityVisits(4, $calm->id, '198.51.100.2');
    expect($monitor->checkActivity())->toBe(1);

    $incident = activityIncidents('user_activity_burst')->sole();
    expect($incident->user_id)->toBe($busy->id)
        ->and($incident->description)->toContain('6 запросов')
        ->and($incident->description)->toContain('/announcement/5 ×6');
    Telegraph::assertSent('Подозрительно высокая активность пользователя', exact: false);
});

test('a guest IP with too many requests is flagged, a long pause in checks is not', function () {
    config()->set('monitoring.activity.guest_ip_requests', 5);
    $monitor = app(ActivityMonitor::class);
    $monitor->checkActivity();

    recordActivityVisits(5, null, '203.0.113.50');
    $monitor->checkActivity();
    expect(activityIncidents('ip_activity_burst')->sole()->ip)->toBe('203.0.113.50');

    // Планировщик стоял час — накопленное нельзя считать «за пять минут».
    recordActivityVisits(5, null, '203.0.113.51');
    Visit::query()->where('ip_address', '203.0.113.51')->update(['created_at' => now()->subHour()]);
    $monitor->checkActivity();
    expect(activityIncidents('ip_activity_burst'))->toHaveCount(1);
});

// --- Медленные ответы ---

test('a route that keeps answering slowly raises an incident', function () {
    config()->set('monitoring.slow_requests.threshold_ms', 0);
    config()->set('monitoring.slow_requests.count', 3);
    Route::middleware('web')->get('/__monitoring/slow', fn () => 'ok');

    $this->get('/__monitoring/slow');
    $this->get('/__monitoring/slow');
    expect(activityIncidents('slow_responses'))->toBeEmpty();

    $this->get('/__monitoring/slow?signature=secret-token');

    $incident = activityIncidents('slow_responses')->sole();
    expect($incident->section)->toBe('GET /__monitoring/slow')
        ->and($incident->severity)->toBe(IncidentSeverity::MEDIUM)
        // Подписанные ссылки и токены из адреса в Telegram не уходят.
        ->and($incident->description)->not->toContain('secret-token');
});

test('fast responses are not counted', function () {
    config()->set('monitoring.slow_requests.count', 1);
    Route::middleware('web')->get('/__monitoring/fast', fn () => 'ok');

    $this->get('/__monitoring/fast');

    expect(activityIncidents('slow_responses'))->toBeEmpty();
});

// --- Разделы ---

test('a section failing twice in a row is an incident that closes itself when it recovers', function () {
    config()->set('app.url', 'https://jumystap.test');
    $state = ['adsDown' => true];
    Http::fake(function ($request) use (&$state) {
        return $state['adsDown'] && str_ends_with($request->url(), '/ads')
            ? Http::response('', 502)
            : Http::response('ok');
    });
    $monitor = app(ActivityMonitor::class);

    expect($monitor->checkSections()['/ads'])->toBe('HTTP 502');
    expect(activityIncidents('section_unavailable'))->toBeEmpty();

    $monitor->checkSections();
    $incident = activityIncidents('section_unavailable')->sole();
    expect($incident->title)->toBe('Раздел «Объявления» недоступен')
        ->and($incident->severity)->toBe(IncidentSeverity::HIGH);

    $state['adsDown'] = false;
    expect($monitor->checkSections()['/ads'])->toBe('ok');
    expect($incident->fresh()->status)->toBe(IncidentStatus::RESOLVED);
});

// --- Ошибки JavaScript ---

test('the same browser error repeated becomes an incident with the page', function () {
    config()->set('monitoring.client_errors.count', 3);

    sendClientError()->assertNoContent();
    sendClientError(['source' => 'https://jumystap.test/build/assets/app-1.js?v=3']);
    expect(activityIncidents('client_error'))->toBeEmpty();

    sendClientError(ip: '198.51.100.21');

    $incident = activityIncidents('client_error')->sole();
    expect($incident->section)->toBe('Страница /announcements')
        ->and($incident->description)->toContain('app-1.js:12');
    Telegraph::assertSent('Ошибка JavaScript на странице', exact: false);
});

test('one address repeating an error cannot raise an incident on its own', function () {
    config()->set('monitoring.client_errors.count', 3);

    foreach (range(1, 6) as $attempt) {
        sendClientError()->assertNoContent();
    }
    expect(activityIncidents('client_error'))->toBeEmpty();

    sendClientError(ip: '198.51.100.99');
    expect(activityIncidents('client_error'))->toHaveCount(1);
});

test('browser extension noise and malformed reports are ignored', function () {
    config()->set('monitoring.client_errors.count', 1);
    config()->set('monitoring.client_errors.min_ips', 1);

    sendClientError(['message' => 'Script error.'])->assertNoContent();
    sendClientError(['source' => 'chrome-extension://abc/content.js'])->assertNoContent();
    sendClientError(['type' => 'whatever'])->assertUnprocessable();

    expect(activityIncidents('client_error'))->toBeEmpty();
});

// --- Дневные лимиты ---

test('hitting the daily response or contact limit is reported for the user', function () {
    $user = User::factory()->create();
    $this->mock(AnnouncementService::class)->shouldReceive('respondToAnnouncement')
        ->andThrow(new TooManyRequestsHttpException(60, 'Лимит откликов'));
    $this->mock(AdService::class)->shouldReceive('contactAd')
        ->andThrow(new TooManyRequestsHttpException(60, 'Лимит обращений'));

    $this->actingAs($user)->withHeader('X-Inertia', 'true')->post('/connect/5')->assertSessionHasErrors('connect');
    $this->actingAs($user)->withHeader('X-Inertia', 'true')->post('/ad/connect/7')->assertSessionHasErrors('connect');

    $incidents = activityIncidents('daily_limit_reached');
    expect($incidents)->toHaveCount(2)
        ->and($incidents->pluck('user_id')->unique()->all())->toBe([$user->id]);
});

test('a section that slows down and then fails is escalated', function () {
    config()->set('app.url', 'https://jumystap.test');
    $state = ['ads' => 'slow'];
    Http::fake(function ($request) use (&$state) {
        if (! str_ends_with($request->url(), '/ads')) {
            return Http::response('ok');
        }

        return $state['ads'] === 'down' ? Http::response('', 502) : Http::response('ok');
    });
    config()->set('monitoring.sections.slow_ms', -1); // любой ответ «медленный»
    $monitor = app(ActivityMonitor::class);

    $monitor->checkSections();
    $monitor->checkSections();
    $incident = activityIncidents('section_unavailable')->where('section', 'Объявления (/ads)')->sole();
    expect($incident->severity)->toBe(IncidentSeverity::MEDIUM)
        ->and($incident->title)->toBe('Раздел «Объявления» открывается медленно');

    $state['ads'] = 'down';
    config()->set('monitoring.sections.slow_ms', 5000);
    $monitor->checkSections();

    expect($incident->fresh()->severity)->toBe(IncidentSeverity::HIGH)
        ->and($incident->fresh()->title)->toBe('Раздел «Объявления» недоступен');
    Telegraph::assertSent('Проблема стала серьёзнее', exact: false);
});

test('a section answering with a redirect is available', function () {
    config()->set('app.url', 'http://jumystap.test');
    Http::fake(fn () => Http::response('', 301, ['Location' => 'https://jumystap.test/']));

    $results = app(ActivityMonitor::class)->checkSections();
    app(ActivityMonitor::class)->checkSections();

    expect(array_unique(array_values($results)))->toBe(['ok'])
        ->and(activityIncidents('section_unavailable'))->toBeEmpty();
});

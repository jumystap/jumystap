<?php

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Services\Monitoring\IncidentService;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;
use Illuminate\Support\Facades\DB;

// Ядро бота обнаружения ошибок: инциденты, склейка повторов, статусы, напоминания, сводка.

function monitoringFakeTelegram(): void
{
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    Telegraph::fake();
}

function reportTestIncident(IncidentSeverity $severity = IncidentSeverity::HIGH, string $title = 'Что-то сломалось'): ?Incident
{
    return app(IncidentService::class)->report('test', $severity, $title, 'подробности', ['section' => 'GET /announcements', 'ip' => '203.0.113.9']);
}

test('a new problem becomes an incident and is sent to Telegram with status buttons', function () {
    monitoringFakeTelegram();

    $incident = reportTestIncident();

    expect($incident->status)->toBe(IncidentStatus::DETECTED)
        ->and($incident->severity)->toBe(IncidentSeverity::HIGH)
        ->and($incident->occurrences)->toBe(1);

    Telegraph::assertSent('Что-то сломалось', exact: false);
    Telegraph::assertSent('GET /announcements', exact: false);
    Telegraph::assertSent('203.0.113.9', exact: false);
});

test('repeats of an open problem are counted without new messages', function () {
    monitoringFakeTelegram();
    reportTestIncident();

    Telegraph::fake();
    $incident = reportTestIncident();
    reportTestIncident();

    expect(Incident::query()->count())->toBe(1)
        ->and($incident->fresh()->occurrences)->toBe(3);
    Telegraph::assertNothingSent();
});

test('repeats of an open problem are counted in one incident', function () {
    monitoringFakeTelegram();

    reportTestIncident();
    reportTestIncident();

    expect(Incident::query()->count())->toBe(1)
        ->and(Incident::query()->value('occurrences'))->toBe(2);
});

test('a problem that comes back after being resolved opens a new incident', function () {
    monitoringFakeTelegram();
    $first = reportTestIncident();

    app(IncidentService::class)->changeStatus($first, IncidentStatus::RESOLVED, 'Айгерим (админка)');
    $second = reportTestIncident();

    expect($second->id)->not->toBe($first->id)
        ->and($first->fresh()->status)->toBe(IncidentStatus::RESOLVED)
        ->and($first->fresh()->resolved_at)->not->toBeNull()
        ->and($first->fresh()->status_changed_by)->toBe('Айгерим (админка)');
    Telegraph::assertSent('устранена', exact: false);
});

test('without a configured chat the incident is still recorded', function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', null);
    Telegraph::fake();

    reportTestIncident();

    expect(Incident::query()->count())->toBe(1);
    Telegraph::assertNothingSent();
});

test('unresolved incidents are reminded according to their severity', function () {
    monitoringFakeTelegram();
    $critical = reportTestIncident(IncidentSeverity::CRITICAL, 'Критичная проблема');
    $high = reportTestIncident(IncidentSeverity::HIGH, 'Высокая проблема');
    $low = reportTestIncident(IncidentSeverity::LOW, 'Мелкая проблема');
    $inProgress = reportTestIncident(IncidentSeverity::CRITICAL, 'Критичная, но в работе');
    app(IncidentService::class)->changeStatus($inProgress, IncidentStatus::IN_PROGRESS, 'test');

    // Прошло 61 минута: напомнить пора только о критичных (интервал 60 мин); высокие — через 4 часа,
    // низкие — никогда. «В работе» тоже не решено — о нём напоминаем.
    $this->travel(61)->minutes();
    $this->artisan('app:monitoring:remind')->expectsOutput('Напоминаний отправлено: 2')->assertSuccessful();

    Telegraph::assertSent('Напоминание', exact: false);
    expect($critical->fresh()->last_notified_at->isToday())->toBeTrue()
        ->and($high->fresh()->last_notified_at->lt(now()->subHour()))->toBeTrue()
        ->and($low->fresh()->last_notified_at->lt(now()->subHour()))->toBeTrue();

    // Сразу повторно — уже не пора.
    $this->artisan('app:monitoring:remind')->expectsOutput('Напоминаний отправлено: 0');
});

test('the weekly digest counts detected, resolved and open incidents', function () {
    monitoringFakeTelegram();
    $resolved = reportTestIncident(IncidentSeverity::HIGH, 'Починили');
    reportTestIncident(IncidentSeverity::CRITICAL, 'Висит до сих пор');
    app(IncidentService::class)->changeStatus($resolved, IncidentStatus::RESOLVED, 'test');

    $this->artisan('app:monitoring:weekly-digest')->assertSuccessful();

    Telegraph::assertSent('Сводка за неделю', exact: false);
    Telegraph::assertSent('Выявлено: <b>2</b>', exact: false);
    Telegraph::assertSent('Устранено: <b>1</b>', exact: false);
    Telegraph::assertSent('Висит до сих пор', exact: false);
});

// --- Ошибки базы ---

test('SQL errors are split by the place in our code and never carry the bound values', function () {
    monitoringFakeTelegram();
    $taken = App\Models\User::factory()->create(['phone' => '77011112233']);
    $duplicate = ['name' => 'x', 'email' => 'dup@example.com', 'phone' => $taken->phone, 'password' => '$2y$12$secrethash', 'role_id' => $taken->role_id];
    $service = app(IncidentService::class);

    // Laravel бросает любую SQL-ошибку из одной своей строки; места в нашем коде — разные.
    try {
        DB::table('users')->insert($duplicate);
    } catch (Illuminate\Database\QueryException $first) {
        $service->reportException($first);
    }

    try {
        DB::table('users')->insert($duplicate);
    } catch (Illuminate\Database\QueryException $second) {
        $service->reportException($second);
    }

    $incidents = Incident::query()->where('type', 'server_error')->get();
    expect($incidents)->toHaveCount(2);
    foreach ($incidents as $incident) {
        expect($incident->description)->not->toContain('77011112233')
            ->and($incident->description)->not->toContain('secrethash')
            ->and($incident->description)->toContain("Duplicate entry '?'")
            ->and($incident->description)->toContain('insert into `users`')
            ->and($incident->description)->toContain('IncidentServiceTest.php');
    }
    Telegraph::assertNotSent('77011112233', exact: false);
});

test('an unavailable database is one critical incident wherever it fails', function () {
    monitoringFakeTelegram();
    $service = app(IncidentService::class);
    $connectionRefused = fn () => new Illuminate\Database\QueryException(
        'mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused')
    );

    $service->reportException($connectionRefused());
    $service->reportException($connectionRefused());

    $incident = Incident::query()->where('type', 'server_error')->sole();
    expect($incident->severity)->toBe(IncidentSeverity::CRITICAL)
        ->and($incident->title)->toBe('База данных недоступна')
        ->and($incident->occurrences)->toBe(2);
});

// --- Доставка в Telegram ---

test('a message Telegram rejected is sent again by the next reminder run', function () {
    monitoringFakeTelegram();
    Telegraph::fake([DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE => ['ok' => false, 'description' => 'Bad Request: chat not found']]);

    $incident = reportTestIncident(IncidentSeverity::LOW);
    expect($incident->fresh()->last_notified_at)->toBeNull();

    Telegraph::fake();
    expect(app(IncidentService::class)->remindUnresolved())->toBe(1);

    expect($incident->fresh()->last_notified_at)->not->toBeNull();
    Telegraph::assertSent('Что-то сломалось', exact: false);
    // Отправлено как новое, а не как «напоминание».
    Telegraph::assertNotSent('Напоминание', exact: false);
});

test('alerts still go out when the bot record cannot be read from the database', function () {
    monitoringFakeTelegram();
    $notifier = app(App\Services\Monitoring\IncidentNotifier::class);
    expect($notifier->sendText('первое сообщение'))->toBeTrue(); // токен запомнен

    TelegraphBot::query()->delete();

    expect($notifier->sendText('база недоступна'))->toBeTrue();
    Telegraph::assertSent('база недоступна');

    Illuminate\Support\Facades\Cache::store('file')->forget('monitoring:telegram-bot-token');
});

test('a burst of incidents of one type becomes one summary instead of a flood', function () {
    monitoringFakeTelegram();
    config()->set('monitoring.flood.per_type', 2);
    $service = app(IncidentService::class);

    foreach (range(1, 5) as $i) {
        $service->report('client_error', IncidentSeverity::MEDIUM, "Ошибка {$i}", null, [], 'flood-'.$i);
    }

    expect(Incident::query()->count())->toBe(5);
    Telegraph::assertSent('Ошибка 1', exact: false);
    Telegraph::assertSent('Ошибка 2', exact: false);
    Telegraph::assertNotSent('Ошибка 4', exact: false);
    Telegraph::assertSent('Много однотипных инцидентов', exact: false);
});

test('many due reminders arrive as one message', function () {
    monitoringFakeTelegram();
    config()->set('monitoring.flood.per_type', 2);

    foreach (range(1, 3) as $i) {
        app(IncidentService::class)->report('test-'.$i, IncidentSeverity::CRITICAL, "Сбой {$i}", null, [], 'reminder-'.$i);
    }
    Telegraph::fake();
    $this->travel(2)->hours();

    expect(app(IncidentService::class)->remindUnresolved())->toBe(3);

    Telegraph::assertSent('Не решено: 3', exact: false);
    Telegraph::assertNotSent('⏰ <b>Напоминание', exact: false);
});

// --- Статусы и важность ---

test('a resolved incident cannot be reopened by an old button', function () {
    monitoringFakeTelegram();
    $incident = reportTestIncident();
    $service = app(IncidentService::class);

    expect($service->changeStatus($incident, IncidentStatus::RESOLVED, 'тест'))->toBeTrue()
        ->and($service->changeStatus($incident->fresh(), IncidentStatus::IN_PROGRESS, 'тест'))->toBeFalse()
        ->and($incident->fresh()->status)->toBe(IncidentStatus::RESOLVED);
});

test('a problem that gets worse raises the severity of the open incident and alerts again', function () {
    monitoringFakeTelegram();
    $service = app(IncidentService::class);

    $service->report('section_unavailable', IncidentSeverity::MEDIUM, 'Раздел открывается медленно', null, [], 'section|/ads');
    $incident = $service->report('section_unavailable', IncidentSeverity::HIGH, 'Раздел недоступен', 'HTTP 502', [], 'section|/ads');

    expect($incident->fresh()->severity)->toBe(IncidentSeverity::HIGH)
        ->and($incident->fresh()->title)->toBe('Раздел недоступен')
        ->and(Incident::query()->count())->toBe(1);
    Telegraph::assertSent('Проблема стала серьёзнее', exact: false);
});

test('an incident being recorded by a parallel request is not recorded twice', function () {
    monitoringFakeTelegram();
    config()->set('monitoring.lock_wait_seconds', 0);
    // Параллельный запрос держит замок на этот же отпечаток.
    $lock = Illuminate\Support\Facades\Cache::lock('monitoring:incident:'.sha1('parallel-fp'), 10);
    $lock->get();

    $result = app(IncidentService::class)->report('test', IncidentSeverity::HIGH, 'Параллельно', null, [], 'parallel-fp');

    expect($result)->toBeNull()
        ->and(Incident::query()->count())->toBe(0);
    Telegraph::assertNothingSent();

    $lock->release();
    app(IncidentService::class)->report('test', IncidentSeverity::HIGH, 'Параллельно', null, [], 'parallel-fp');
    expect(Incident::query()->count())->toBe(1);
});

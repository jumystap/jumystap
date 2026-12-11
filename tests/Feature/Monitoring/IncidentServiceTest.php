<?php

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Services\Monitoring\IncidentService;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;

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

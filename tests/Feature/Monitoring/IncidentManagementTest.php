<?php

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\Roles;
use App\Models\Incident;
use App\Models\User;
use App\Services\Monitoring\IncidentService;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;

// Смена статуса инцидента: кнопками в Telegram и на странице «Инциденты» в админке.

beforeEach(function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    Telegraph::fake();
});

function managedIncident(IncidentSeverity $severity = IncidentSeverity::HIGH): Incident
{
    return app(IncidentService::class)->report('test', $severity, 'Сломалась форма', null, ['section' => 'POST /register']);
}

function pressIncidentButton(string $action, int $incidentId, string $chatId)
{
    return test()->postJson('/telegraph/fake-token/webhook', [
        'update_id' => random_int(1, 999999),
        'callback_query' => [
            'id' => (string) random_int(1, 999999),
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Айгерим', 'username' => 'aigerim'],
            'message' => [
                'message_id' => 10,
                'date' => now()->timestamp,
                'chat' => ['id' => (int) $chatId, 'type' => 'group', 'title' => 'Инциденты'],
                'text' => 'Сломалась форма',
            ],
            'data' => "action:{$action};id:{$incidentId}",
        ],
    ]);
}

// --- Telegram ---

test('pressing "in progress" and "resolved" in the alerts chat changes the status', function () {
    $incident = managedIncident();

    pressIncidentButton('incidentProgress', $incident->id, '-100777')->assertSuccessful();
    expect($incident->fresh()->status)->toBe(IncidentStatus::IN_PROGRESS)
        ->and($incident->fresh()->status_changed_by)->toBe('@aigerim (Telegram)');

    pressIncidentButton('incidentResolve', $incident->id, '-100777')->assertSuccessful();
    expect($incident->fresh()->status)->toBe(IncidentStatus::RESOLVED)
        ->and($incident->fresh()->resolved_at)->not->toBeNull();
    Telegraph::assertSent('устранена — @aigerim (Telegram)', exact: false);
});

test('buttons pressed outside the alerts chat change nothing', function () {
    $incident = managedIncident();

    pressIncidentButton('incidentResolve', $incident->id, '-100999')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(IncidentStatus::DETECTED);
});

// --- Админка ---

test('the incidents page lists problems with open counts and filters', function () {
    $admin = User::factory()->role(Roles::ADMIN)->create();
    managedIncident(IncidentSeverity::CRITICAL);
    $resolved = app(IncidentService::class)->report('test', IncidentSeverity::LOW, 'Старая проблема');
    app(IncidentService::class)->changeStatus($resolved, IncidentStatus::RESOLVED, 'test');

    $this->actingAs($admin)
        ->get('/admin/incidents')
        ->assertOk()
        ->assertSee('Сломалась форма')
        ->assertSee('Старая проблема')
        ->assertSee('Критическая: 1');

    $this->get('/admin/incidents?status=resolved')
        ->assertOk()
        ->assertSee('Старая проблема')
        ->assertDontSee('Сломалась форма');
});

test('an admin changes the status from the incidents page', function () {
    $admin = User::factory()->role(Roles::ADMIN)->create(['name' => 'Админ Тест']);
    $incident = managedIncident();

    $this->actingAs($admin)
        ->from('/admin/incidents')
        ->post("/admin/incidents/{$incident->id}/status", ['status' => 'resolved'])
        ->assertRedirect('/admin/incidents');

    expect($incident->fresh()->status)->toBe(IncidentStatus::RESOLVED)
        ->and($incident->fresh()->status_changed_by)->toBe('Админ Тест (админка)');
});

test('only staff can see and change incidents', function () {
    $seeker = User::factory()->role(Roles::EMPLOYEE)->create();
    $incident = managedIncident();

    $this->actingAs($seeker)->get('/admin/incidents')->assertRedirect(route('admin.login'));
    $this->post("/admin/incidents/{$incident->id}/status", ['status' => 'resolved'])->assertRedirect(route('admin.login'));

    expect($incident->fresh()->status)->toBe(IncidentStatus::DETECTED);
});

test('an old "in progress" button does not reopen a resolved incident', function () {
    $incident = managedIncident();
    pressIncidentButton('incidentResolve', $incident->id, '-100777')->assertSuccessful();

    pressIncidentButton('incidentProgress', $incident->id, '-100777')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(IncidentStatus::RESOLVED)
        ->and($incident->fresh()->resolved_at)->not->toBeNull();
    Telegraph::assertRepliedWebhook('Уже: Устранена');
});

test('the incidents page cannot move an incident back to "detected"', function () {
    $admin = User::factory()->role(Roles::ADMIN)->create();
    $incident = managedIncident();
    app(IncidentService::class)->changeStatus($incident, IncidentStatus::IN_PROGRESS, 'тест');

    $this->actingAs($admin)
        ->post("/admin/incidents/{$incident->id}/status", ['status' => 'detected'])
        ->assertSessionHasErrors('status');

    expect($incident->fresh()->status)->toBe(IncidentStatus::IN_PROGRESS);
});

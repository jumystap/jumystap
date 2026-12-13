<?php

use App\Enums\IncidentSeverity;
use App\Enums\Roles;
use App\Models\AdminAction;
use App\Models\Incident;
use App\Models\User;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;

// Журнал действий в админке и подозрительная активность админов.

beforeEach(function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    Telegraph::fake();
    // Днём: ночная активность проверяется отдельным тестом.
    $this->travelTo(now(config('app.timezone'))->setTime(14, 0));
});

function auditedActions()
{
    // admin.session — отметка «админ работал с этого IP», её пишет любая страница админки.
    return AdminAction::query()->where('action', '!=', 'admin.session');
}

function adminIncidents(string $type)
{
    return Incident::query()->where('type', $type)->get();
}

function auditAdmin(Roles $role = Roles::ADMIN): User
{
    return User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);
}

function updateUserAsAdmin(User $admin, User $target, array $override = [])
{
    return test()->actingAs($admin)->put(route('admin.users.update', $target), array_merge([
        'name' => $target->name,
        'phone' => $target->phone,
        'email' => $target->email,
    ], $override));
}

test('admin changes are logged without passwords, views without user data are not', function () {
    $admin = auditAdmin();
    $target = User::factory()->create();

    $this->actingAs($admin)->get(route('admin.incidents.index'))->assertOk();
    updateUserAsAdmin($admin, $target, ['password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
        ->assertRedirect();

    $action = auditedActions()->sole();
    expect($action->user_id)->toBe($admin->id)
        ->and($action->action)->toBe('admin.users.update')
        ->and($action->method)->toBe('PUT')
        ->and($action->input['password'])->toBe('***')
        ->and($action->input['password_confirmation'])->toBe('***')
        ->and($action->input)->not->toHaveKey('_token')
        ->and(json_encode($action->input))->not->toContain('new-secret-1');

    $incident = adminIncidents('admin_password_changed')->sole();
    expect($incident->severity)->toBe(IncidentSeverity::LOW)
        ->and($incident->description)->toContain("#{$target->id}");
});

test('viewing verification codes is logged as a sensitive read', function () {
    $admin = auditAdmin();

    $this->actingAs($admin)->get(route('admin.codes.index'))->assertOk();

    expect(auditedActions()->sole()->action)->toBe('admin.codes.index');
});

test('mass deletions by one admin raise an incident', function () {
    config()->set('monitoring.admin.destructive_actions', 3);
    $admin = auditAdmin();
    $users = User::factory()->count(3)->create();

    $this->actingAs($admin)->delete(route('admin.users.destroy', $users[0]));
    $this->actingAs($admin)->delete(route('admin.users.destroy', $users[1]));
    expect(adminIncidents('admin_mass_actions'))->toBeEmpty();

    $this->actingAs($admin)->delete(route('admin.users.destroy', $users[2]));

    $incident = adminIncidents('admin_mass_actions')->sole();
    expect($incident->user_id)->toBe($admin->id)
        ->and($incident->severity)->toBe(IncidentSeverity::HIGH);
    Telegraph::assertSent('Массовые удаления в админке', exact: false);
});

test('frequent exports by one admin raise an incident', function () {
    config()->set('monitoring.admin.exports_per_hour', 2);
    $admin = auditAdmin();

    $this->actingAs($admin)->get(route('admin.placement-surveys.export'))->assertOk();
    expect(adminIncidents('admin_mass_export'))->toBeEmpty();
    $this->actingAs($admin)->get(route('admin.placement-surveys.export'))->assertOk();

    expect(adminIncidents('admin_mass_export')->sole()->user_id)->toBe($admin->id);
});

test('changes made at night are flagged once per admin and night', function () {
    $admin = auditAdmin();
    $target = User::factory()->create();
    $this->travelTo(now(config('app.timezone'))->setTime(3, 15));

    updateUserAsAdmin($admin, $target);
    updateUserAsAdmin($admin, $target);

    $incident = adminIncidents('admin_night_activity')->sole();
    expect($incident->occurrences)->toBe(2)
        ->and($incident->description)->toContain('03:15');
});

test('repeated failed admin logins raise an incident and are logged without the password', function () {
    config()->set('monitoring.admin.failed_logins', 3);

    foreach (range(1, 3) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->post('/admin/login', ['email' => 'boss@example.com', 'password' => 'guess-'.$attempt])
            ->assertSessionHasErrors('email');
    }

    expect(adminIncidents('admin_failed_logins')->sole()->ip)->toBe('192.0.2.10');
    $logged = AdminAction::query()->where('action', 'admin.login.failed')->get();
    expect($logged)->toHaveCount(3)
        ->and($logged->first()->input)->toBe(['email' => 'boss@example.com', 'password' => '***']);
});

test('an admin login from an IP unseen for this admin is flagged, the first ever login is not', function () {
    $admin = auditAdmin();
    $login = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('admin.index'));

    $login('192.0.2.1');
    auth()->logout();
    $login('192.0.2.1');
    auth()->logout();
    expect(adminIncidents('admin_new_ip'))->toBeEmpty();

    $login('192.0.2.99');

    $incident = adminIncidents('admin_new_ip')->sole();
    expect($incident->ip)->toBe('192.0.2.99')
        ->and($incident->user_id)->toBe($admin->id);
});

test('ordinary users logging in through the admin form are not tracked as admins', function () {
    $user = User::factory()->create(['email' => 'seeker@example.com']);

    $this->post('/admin/login', ['email' => 'seeker@example.com', 'password' => 'password']);

    expect(AdminAction::query()->count())->toBe(0);
});

test('the audit log is visible to admins only and can be filtered', function () {
    $admin = auditAdmin();
    $moderator = auditAdmin(Roles::MODERATOR);
    AdminAction::query()->create(['user_id' => $moderator->id, 'action' => 'admin.users.destroy', 'method' => 'DELETE', 'path' => '/admin/users/5', 'created_at' => now()]);
    AdminAction::query()->create(['user_id' => $moderator->id, 'action' => 'admin.ads.approve', 'method' => 'POST', 'path' => '/admin/ads/7/approve', 'created_at' => now()]);

    $this->actingAs($admin)->get(route('admin.audit-log.index', ['action' => 'users.destroy']))
        ->assertOk()
        ->assertSee('/admin/users/5')
        ->assertDontSee('/admin/ads/7/approve');

    $this->actingAs($moderator)->get(route('admin.audit-log.index'))->assertForbidden();
});

test('old audit records are pruned', function () {
    AdminAction::query()->create(['action' => 'admin.users.update', 'method' => 'PUT', 'path' => '/admin/users/1', 'created_at' => now()->subDays(400)]);
    AdminAction::query()->create(['action' => 'admin.users.update', 'method' => 'PUT', 'path' => '/admin/users/2', 'created_at' => now()->subDays(10)]);

    $this->artisan('model:prune', ['--model' => [AdminAction::class]])->assertSuccessful();

    expect(AdminAction::query()->pluck('path')->all())->toBe(['/admin/users/2']);
});

test('an admin session from a new IP is flagged even without the admin login form', function () {
    $admin = auditAdmin();
    AdminAction::query()->create(['user_id' => $admin->id, 'action' => 'admin.login', 'method' => 'POST', 'path' => '/admin/login', 'ip' => '192.0.2.1', 'created_at' => now()->subDay()]);

    // Вход через обычный /login пускает в админку любую роль — здесь сессия уже есть.
    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get(route('admin.index'))->assertOk();
    expect(adminIncidents('admin_new_ip'))->toBeEmpty();

    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->get(route('admin.index'))->assertOk();
    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->get(route('admin.users.index'))->assertOk();

    $incident = adminIncidents('admin_new_ip')->sole();
    expect($incident->ip)->toBe('198.51.100.77')
        ->and($incident->section)->toBe('GET /admin/index');
});

test('a rejected password change is logged as rejected and raises no alert', function () {
    $admin = auditAdmin();
    $target = User::factory()->create();

    updateUserAsAdmin($admin, $target, ['password' => 'new-secret-1', 'password_confirmation' => 'other-secret'])
        ->assertSessionHasErrors('password');

    expect(adminIncidents('admin_password_changed'))->toBeEmpty()
        ->and(auditedActions()->sole()->status)->toBe(422);
});

test('a password typed into the admin login field is masked', function () {
    config()->set('monitoring.admin.failed_logins', 1);

    $this->post('/admin/login', ['email' => 'MySecretPassw0rd', 'password' => 'x']);

    expect(AdminAction::query()->sole()->input['email'])->toBe('***');
    expect(adminIncidents('admin_failed_logins')->sole()->description)->not->toContain('MySecretPassw0rd');
    Telegraph::assertNotSent('MySecretPassw0rd', exact: false);
});

test('admin actions still work when the audit checks fail', function () {
    $admin = auditAdmin();
    $target = User::factory()->create();
    $this->partialMock(App\Repositories\AdminActionRepository::class)
        ->shouldReceive('countDestructiveSince')
        ->andThrow(new RuntimeException('lock wait timeout'));

    $this->actingAs($admin)->delete(route('admin.users.destroy', $target))->assertRedirect(route('admin.users.index'));

    expect($target->fresh()->trashed())->toBeTrue();
});

test('views of user data are logged and a run of them raises an incident', function () {
    config()->set('monitoring.admin.user_data_reads_per_10_minutes', 3);
    $moderator = auditAdmin(Roles::MODERATOR);
    $seeker = User::factory()->create();

    $this->actingAs($moderator)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($moderator)->get(route('admin.users.edit', $seeker))->assertOk();
    expect(adminIncidents('admin_mass_user_data_reads'))->toBeEmpty();

    $this->actingAs($moderator)->get(route('admin.users.index', ['page' => 2]))->assertOk();

    expect(auditedActions()->pluck('action')->all())->toBe(['admin.users.index', 'admin.users.edit', 'admin.users.index']);
    $incident = adminIncidents('admin_mass_user_data_reads')->sole();
    expect($incident->user_id)->toBe($moderator->id)
        ->and($incident->severity)->toBe(IncidentSeverity::MEDIUM);
});

<?php

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\Roles;
use App\Models\FeedbackApplication;
use App\Models\Incident;
use App\Models\User;
use App\Services\UserService;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

// Детекторы бота обнаружения ошибок — через настоящие HTTP-запросы сайта.

beforeEach(function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'monitoring-bot']);
    config()->set('monitoring.alerts_chat_id', '-100777');
    config()->set('services.telegram.feedback_chat_id', '-100500');
    Telegraph::fake();
    Http::fake();
    DB::table('roles')->updateOrInsert(['id' => Roles::EMPLOYEE->value], ['name' => 'employee', 'name_kz' => 'employee', 'name_ru' => 'employee']);
});

function incidentsOfType(string $type)
{
    return Incident::query()->where('type', $type)->get();
}

function registrationPayload(string $phone, array $override = []): array
{
    return array_merge([
        'name' => 'Test User', 'phone' => $phone, 'email' => $phone.'@example.com',
        'password' => 'secret123', 'role' => 'employee',
        'verificationCode' => verifiedPhoneCode($phone),
    ], $override);
}

// --- Ошибки сайта ---

test('an unhandled server error becomes one incident with the section and user', function () {
    Route::middleware('web')->get('/__monitoring/boom', fn () => throw new RuntimeException('Сломалось на проде'));
    $user = User::factory()->create();

    $this->actingAs($user)->get('/__monitoring/boom')->assertStatus(500);
    $this->actingAs($user)->get('/__monitoring/boom')->assertStatus(500);

    $incident = incidentsOfType('server_error')->sole();
    expect($incident->section)->toBe('GET /__monitoring/boom')
        ->and($incident->user_id)->toBe($user->id)
        ->and($incident->severity)->toBe(IncidentSeverity::HIGH)
        ->and($incident->occurrences)->toBe(2)
        ->and($incident->description)->toContain('Сломалось на проде');
    Telegraph::assertSent('Ошибка на сайте: RuntimeException', exact: false);
});

test('not found pages and validation errors are not incidents', function () {
    $this->get('/__monitoring/no-such-page')->assertNotFound();
    $this->postJson('/feedback-applications', [])->assertUnprocessable();

    expect(Incident::query()->count())->toBe(0);
});

// --- Вход ---

test('many failed logins from one IP raise an incident', function () {
    config()->set('monitoring.failed_logins.per_ip', 3);
    config()->set('monitoring.failed_logins.per_phone', 100);

    foreach (['77010000001', '77010000002'] as $phone) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/login', ['phone' => $phone, 'password' => 'wrong']);
    }
    expect(incidentsOfType('failed_logins_ip'))->toBeEmpty();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/login', ['phone' => '77010000003', 'password' => 'wrong']);

    $incident = incidentsOfType('failed_logins_ip')->sole();
    expect($incident->ip)->toBe('203.0.113.7');
    Telegraph::assertSent('Много неудачных входов с одного IP', exact: false);
});

test('repeated failed logins into one account raise an incident with the account', function () {
    config()->set('monitoring.failed_logins.per_phone', 3);
    $user = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$attempt}"])->post('/login', ['phone' => $user->phone, 'password' => 'wrong']);
    }

    $incident = incidentsOfType('failed_logins_account')->sole();
    expect($incident->user_id)->toBe($user->id)
        ->and($incident->description)->not->toContain($user->phone); // номер маскируется
});

test('a successful login is not counted as a failure', function () {
    config()->set('monitoring.failed_logins.per_ip', 1);
    $user = User::factory()->create();

    $this->post('/login', ['phone' => $user->phone, 'password' => 'password']);

    expect(Incident::query()->count())->toBe(0);
});

// --- Регистрация ---

test('registration stores the IP and many accounts from one IP raise an incident', function () {
    config()->set('monitoring.registrations_per_ip.limit', 3);

    foreach (['77070000001', '77070000002'] as $phone) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])->post('/register', registrationPayload($phone));
        auth()->logout();
    }
    expect(User::query()->where('phone', '77070000001')->value('registration_ip'))->toBe('198.51.100.4')
        ->and(incidentsOfType('mass_registration_ip'))->toBeEmpty();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])->post('/register', registrationPayload('77070000003'));

    $incident = incidentsOfType('mass_registration_ip')->sole();
    expect($incident->ip)->toBe('198.51.100.4')
        ->and($incident->context['user_ids'])->toHaveCount(3);
});

test('a spike of failed registrations raises an incident', function () {
    config()->set('monitoring.failed_registrations.limit', 3);
    $existing = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        // Занятый номер — ошибка валидации.
        $this->post('/register', registrationPayload($existing->phone, ['email' => "dup{$attempt}@example.com"]))
            ->assertSessionHasErrors('phone');
    }

    expect(incidentsOfType('failed_registrations_spike'))->toHaveCount(1);
});

test('a registration crash raises a registration error incident', function () {
    $this->mock(UserService::class, function ($mock) {
        $mock->shouldReceive('determineUserStatuses')->andReturn([]);
        $mock->shouldReceive('storeUser')->andThrow(new RuntimeException('insert failed'));
    });

    $this->post('/register', registrationPayload('77070000009'))->assertSessionHasErrors('error');

    $incident = incidentsOfType('registration_error')->sole();
    expect($incident->severity)->toBe(IncidentSeverity::HIGH)
        ->and($incident->description)->toContain('insert failed');
});

// --- Заявки ---

test('an identical application within minutes is flagged as a duplicate', function () {
    $payload = ['name' => 'Айгерим', 'phone' => '77011234567', 'skills' => 'Бариста'];

    $this->postJson('/feedback-applications', $payload)->assertCreated();
    expect(incidentsOfType('application_duplicate'))->toBeEmpty();

    $this->postJson('/feedback-applications', $payload)->assertCreated();

    expect(FeedbackApplication::query()->count())->toBe(2) // ничего не теряем
        ->and(incidentsOfType('application_duplicate')->sole()->severity)->toBe(IncidentSeverity::LOW);
});

test('an application that did not reach the Telegram chat is an incident', function () {
    config()->set('services.telegram.feedback_chat_id', null);

    $this->postJson('/feedback-applications', ['name' => 'Айгерим', 'phone' => '77011234567', 'skills' => 'Бариста'])
        ->assertCreated();

    $incident = incidentsOfType('application_not_delivered')->sole();
    expect($incident->description)->toContain('сохранена на сайте');
});

test('a week without applications raises incidents that close themselves when applications return', function () {
    $this->artisan('app:monitoring:check-applications')->assertSuccessful();

    expect(incidentsOfType('no_new_feedback_applications'))->toHaveCount(1)
        ->and(incidentsOfType('no_new_placement_surveys'))->toHaveCount(1);

    $this->postJson('/feedback-applications', ['name' => 'Айгерим', 'phone' => '77011234567', 'skills' => 'Бариста'])->assertCreated();

    expect(incidentsOfType('no_new_feedback_applications')->sole()->status)->toBe(IncidentStatus::RESOLVED)
        ->and(incidentsOfType('no_new_placement_surveys')->sole()->status)->toBe(IncidentStatus::DETECTED);

    // Повторная проверка не заводит новый инцидент по заявкам, пока они идут.
    $this->artisan('app:monitoring:check-applications');
    expect(incidentsOfType('no_new_feedback_applications'))->toHaveCount(1);
});

// --- Мониторинг не мешает пользователям ---

test('a login with an array instead of a phone is an ordinary failed login, not a server error', function () {
    config()->set('monitoring.failed_logins.per_ip', 1);

    $this->post('/login', ['phone' => ['77010000001'], 'password' => 'wrong'])
        ->assertRedirect()
        ->assertSessionHasErrors();

    expect(incidentsOfType('server_error'))->toBeEmpty()
        // И попытка всё равно посчитана по IP.
        ->and(incidentsOfType('failed_logins_ip'))->toHaveCount(1);
});

test('guessing random phone numbers does not open an incident per number', function () {
    config()->set('monitoring.failed_logins.per_phone', 2);
    config()->set('monitoring.failed_logins.per_ip', 1000);

    foreach (['77010000101', '77010000102', '77010000103'] as $phone) {
        foreach (range(1, 3) as $attempt) {
            $this->post('/login', ['phone' => $phone, 'password' => 'wrong']);
        }
    }

    expect(incidentsOfType('failed_logins_account'))->toBeEmpty();
});

test('registration still succeeds when a monitoring check fails', function () {
    $this->partialMock(App\Repositories\UserRepository::class)
        ->shouldReceive('getRegisteredFromIpSince')
        ->andThrow(new RuntimeException('cache table is locked'));

    $this->post('/register', registrationPayload('77070000555'))->assertRedirect('/profile');

    $this->assertAuthenticated();
    expect(User::query()->where('phone', '77070000555')->exists())->toBeTrue();
});

test('the registration IP never reaches public pages', function () {
    $seeker = User::factory()->role(Roles::EMPLOYEE)->create(['registration_ip' => '203.0.113.200']);

    expect($seeker->toArray())->not->toHaveKey('registration_ip');
    $this->get('/employees')->assertOk()->assertDontSee('203.0.113.200');
    $this->get('/user/'.$seeker->id)->assertOk()->assertDontSee('203.0.113.200');
});

// --- Отправка в Telegram не задерживает ответ ---

function pretendWebServer(): void
{
    // В тестах приложение «консольное», а откладывать отправку нужно только в веб-запросе.
    $property = new ReflectionProperty(app(), 'isRunningInConsole');
    $property->setValue(app(), false);
}

test('in a web request the alert is sent only after the response is ready', function () {
    pretendWebServer();
    Route::middleware('web')->get('/__monitoring/deferred', function () {
        app(App\Services\Monitoring\IncidentService::class)->report('test', IncidentSeverity::HIGH, 'Отложенная тревога');
        Telegraph::assertNothingSent(); // пока пользователь ждёт ответ — в Telegram ничего

        return 'ok';
    });

    $this->get('/__monitoring/deferred')->assertOk();

    Telegraph::assertSent('Отложенная тревога', exact: false);
    expect(incidentsOfType('test')->sole()->last_notified_at)->not->toBeNull();
});

test('a deferred alert still goes out when the page fails with a server error', function () {
    pretendWebServer();
    Route::middleware('web')->get('/__monitoring/deferred-boom', fn () => throw new RuntimeException('Сломалось после деплоя'));

    $this->get('/__monitoring/deferred-boom')->assertStatus(500);

    Telegraph::assertSent('Ошибка на сайте: RuntimeException', exact: false);
});

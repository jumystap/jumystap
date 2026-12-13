<?php

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Регистрация в проекте — по телефону с ролью (UserController::store); после создания
// пользователя UserService ищет его сертификаты в Bitrix — в тестах внешний вызов подменён.

beforeEach(function () {
    Http::fake();
    // Номер из тестов подтверждён кодом из SMS — без этого сервер регистрацию не пропустит.
    verifiedPhoneCode('77071234567');
    // Роль ищется по имени (UserService::storeUser).
    DB::table('roles')->updateOrInsert(
        ['id' => Roles::EMPLOYEE->value],
        ['name' => 'employee', 'name_kz' => 'employee', 'name_ru' => 'employee']
    );
});

test('registration screen can be rendered', function () {
    $this->get('/register')->assertOk();
});

test('new users can register with a phone and a role', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'phone' => '77071234567',
        'email' => 'test@example.com',
        'password' => 'password',
        'role' => 'employee',
        'verificationCode' => '246810',
    ])->assertRedirect('/profile');

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', [
        'phone' => '77071234567',
        'role_id' => Roles::EMPLOYEE->value,
    ]);
});

test('the registration log never contains the password', function () {
    Log::spy();

    $this->post('/register', [
        'name' => 'Test User',
        'phone' => '77071234567',
        'email' => 'test@example.com',
        'password' => 'secret-pass-123',
        'role' => 'employee',
        'verificationCode' => '246810',
    ])->assertRedirect('/profile');

    Log::shouldHaveReceived('info')
        ->withArgs(fn ($message, $context = []) => $message === 'Store user request received'
            && $context['phone'] === '77071234567'
            && ! array_key_exists('password', $context))
        ->once();
});

test('staff roles cannot be chosen at registration', function (string $role) {
    // Роли есть в базе — иначе регистрация упала бы на поиске роли и тест ничего бы не доказал.
    foreach ([Roles::ADMIN, Roles::MODERATOR, Roles::NON_GRADUATE] as $staffRole) {
        DB::table('roles')->updateOrInsert(
            ['id' => $staffRole->value],
            ['name' => strtolower($staffRole->name), 'name_kz' => 'x', 'name_ru' => 'x']
        );
    }

    $this->post('/register', [
        'name' => 'Test User',
        'phone' => '77071234567',
        'email' => 'test@example.com',
        'password' => 'password',
        'role' => $role,
        'verificationCode' => '246810',
    ])->assertSessionHasErrors('role');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['phone' => '77071234567']);
})->with(['admin', 'moderator', 'non_graduate']);

test('a phone can be registered only once', function () {
    $existing = User::factory()->create();

    $this->post('/register', [
        'name' => 'Test User',
        'phone' => $existing->phone,
        'email' => 'other@example.com',
        'password' => 'password',
        'role' => 'employee',
        'verificationCode' => '246810',
    ])->assertSessionHasErrors('phone');

    $this->assertGuest();
});

test('after registration an off-site redirect target is ignored', function (string $target) {
    $this->post('/register', [
        'name' => 'Test User',
        'phone' => '77071234567',
        'email' => 'test@example.com',
        'password' => 'password',
        'role' => 'employee',
        'verificationCode' => '246810',
        'redirect' => $target,
    ])->assertRedirect('/profile');

    $this->assertAuthenticated();
})->with([
    'protocol-relative' => '//evil.com',
    'backslash' => '/\\evil.com',
    'tab stripped by browser' => "/\t/evil.com",
    'absolute url' => 'https://evil.com',
]);

test('after registration the user is sent to the local redirect target', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'phone' => '77071234567',
        'email' => 'test@example.com',
        'password' => 'password',
        'role' => 'employee',
        'verificationCode' => '246810',
        'redirect' => '/ad/7?connect=true',
    ])->assertRedirect('/ad/7?connect=true');
});

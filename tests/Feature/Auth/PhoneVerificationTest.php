<?php

use App\Enums\Roles;
use App\Models\Code;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

// Код из SMS проверяется на сервере: без него нельзя сменить чужой пароль или занять чужой номер.

beforeEach(function () {
    Http::fake();
    DB::table('roles')->updateOrInsert(
        ['id' => Roles::EMPLOYEE->value],
        ['name' => 'employee', 'name_kz' => 'employee', 'name_ru' => 'employee']
    );
});

function issuePhoneCode(string $phone, string $type, string $code = '135790', array $attributes = []): Code
{
    return Code::query()->create(array_merge([
        'channel' => 1, 'receiver' => $phone, 'code' => $code, 'type' => $type,
    ], $attributes));
}

function checkPhoneCode(string $phone, string $type, string $code, string $ip = '203.0.113.30')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/verify-code', ['channel' => 1, 'receiver' => $phone, 'type' => $type, 'code' => $code]);
}

// --- Смена пароля ---

test('a password cannot be changed with just a phone number', function () {
    $victim = User::factory()->create();

    $this->post('/restore_password', ['phone' => $victim->phone, 'password' => 'hacked-123'])
        ->assertSessionHasErrors('verificationCode');
    $this->post('/restore_password', ['phone' => $victim->phone, 'password' => 'hacked-123', 'verificationCode' => '000000'])
        ->assertSessionHasErrors('verificationCode');

    $this->assertGuest();
    expect(Hash::check('hacked-123', $victim->fresh()->password))->toBeFalse();
});

test('a code that was sent but not confirmed does not change the password', function () {
    $victim = User::factory()->create();
    issuePhoneCode($victim->phone, 'forgot');

    $this->post('/restore_password', ['phone' => $victim->phone, 'password' => 'hacked-123', 'verificationCode' => '135790'])
        ->assertSessionHasErrors('verificationCode');

    expect(Hash::check('hacked-123', $victim->fresh()->password))->toBeFalse();
});

test('the owner changes the password with a confirmed code, once', function () {
    $user = User::factory()->create();
    issuePhoneCode($user->phone, 'forgot');

    checkPhoneCode($user->phone, 'forgot', '135790')->assertOk()->assertJson(['success' => true]);
    $this->post('/restore_password', ['phone' => $user->phone, 'password' => 'new-pass-1', 'verificationCode' => '135790'])
        ->assertRedirect('/profile');

    $this->assertAuthenticatedAs($user);
    expect(Hash::check('new-pass-1', $user->fresh()->password))->toBeTrue();

    auth()->logout();
    $this->post('/restore_password', ['phone' => $user->phone, 'password' => 'again-2', 'verificationCode' => '135790'])
        ->assertSessionHasErrors('verificationCode');
    expect(Hash::check('again-2', $user->fresh()->password))->toBeFalse();
});

test('a confirmation for registration cannot be used to change a password', function () {
    $victim = User::factory()->create();
    verifiedPhoneCode($victim->phone, 'register', '135790');

    $this->post('/restore_password', ['phone' => $victim->phone, 'password' => 'hacked-123', 'verificationCode' => '135790'])
        ->assertSessionHasErrors('verificationCode');

    expect(Hash::check('hacked-123', $victim->fresh()->password))->toBeFalse();
});

test('a confirmation expires after half an hour', function () {
    $user = User::factory()->create();
    verifiedPhoneCode($user->phone, 'forgot', '135790');
    $this->travel(31)->minutes();

    $this->post('/restore_password', ['phone' => $user->phone, 'password' => 'new-pass-1', 'verificationCode' => '135790'])
        ->assertSessionHasErrors('verificationCode');
});

// --- Регистрация ---

test('a phone cannot be registered without confirming it', function (?string $code) {
    $payload = ['name' => 'Test', 'phone' => '77075550101', 'email' => 'a@example.com', 'password' => 'secret123', 'role' => 'employee'];
    verifiedPhoneCode('77075550999', 'register', '135790'); // чужой номер

    $this->post('/register', array_merge($payload, $code === null ? [] : ['verificationCode' => $code]))
        ->assertSessionHasErrors('verificationCode');

    $this->assertGuest();
    expect(User::query()->where('phone', '77075550101')->exists())->toBeFalse();
})->with(['no code' => null, 'code of another phone' => '135790', 'made-up code' => '999999']);

// --- Проверка кода ---

test('a code expires ten minutes after it was sent', function () {
    issuePhoneCode('77075550202', 'register');
    $this->travel(11)->minutes();

    checkPhoneCode('77075550202', 'register', '135790')
        ->assertJson(['success' => false, 'message' => trans('verification.code_expired')]);
});

test('five wrong guesses burn the code and are reported', function () {
    config()->set('monitoring.alerts_chat_id', null);
    issuePhoneCode('77075550303', 'register');

    foreach (['000001', '000002', '000003', '000004'] as $guess) {
        checkPhoneCode('77075550303', 'register', $guess)->assertJson(['success' => false, 'message' => trans('verification.error')]);
    }
    checkPhoneCode('77075550303', 'register', '000005')->assertJson(['message' => trans('verification.too_many_attempts')]);

    // Даже верный код больше не принимается — нужен новый.
    checkPhoneCode('77075550303', 'register', '135790')->assertJson(['success' => false, 'message' => trans('verification.too_many_attempts')]);
    expect(Incident::query()->where('type', 'sms_code_bruteforce')->count())->toBe(1);
});

test('one address cannot check codes faster than twenty a minute', function () {
    config()->set('monitoring.alerts_chat_id', null);

    foreach (range(1, 20) as $i) {
        issuePhoneCode('7707555'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'register');
        checkPhoneCode('7707555'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'register', '000000', '198.51.100.66');
    }

    checkPhoneCode('77075550001', 'register', '135790', '198.51.100.66')
        ->assertJson(['success' => false, 'message' => trans('verification.too_many_attempts')]);
    // Другой адрес проверяет свой код как обычно.
    issuePhoneCode('77075559999', 'register');
    checkPhoneCode('77075559999', 'register', '135790', '198.51.100.67')->assertJson(['success' => true]);
    expect(Incident::query()->where('type', 'sms_code_bruteforce_ip')->sole()->ip)->toBe('198.51.100.66');
});

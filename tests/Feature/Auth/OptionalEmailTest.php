<?php

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Почта при регистрации работодателя необязательна. Без неё сохраняется общая заглушка
// User::NO_EMAIL (как у соискателей), и профиль с ней должен сохраняться.

beforeEach(function () {
    Http::fake();
    DB::table('roles')->updateOrInsert(['id' => Roles::EMPLOYER->value], ['name' => 'employer', 'name_kz' => 'employer', 'name_ru' => 'employer']);
});

function registerEmployerWith(string $phone, ?string $email): \Illuminate\Testing\TestResponse
{
    verifiedPhoneCode($phone);

    return test()->post('/register', array_filter([
        'name' => 'ТОО Ромашка',
        'phone' => $phone,
        'email' => $email,
        'password' => 'password',
        'role' => 'employer',
        'description' => 'Сеть кофеен в Астане, ищем бариста и кассиров в новые точки.',
        'verificationCode' => '246810',
    ], fn ($value) => $value !== null));
}

test('an employer registers without an email', function (?string $email) {
    registerEmployerWith('77071112233', $email)->assertSessionHasNoErrors()->assertRedirect('/profile');

    expect(User::query()->where('phone', '77071112233')->value('email'))->toBe(User::NO_EMAIL);
})->with([
    'field absent' => [null],
    'empty field' => [''],
    'placeholder from the form' => ['77071112233@noemail.local'],
]);

test('several employers without an email do not clash, a real email is kept and must be unique', function () {
    registerEmployerWith('77071112233', '')->assertSessionHasNoErrors();
    auth()->logout();
    registerEmployerWith('77071112244', '')->assertSessionHasNoErrors();
    auth()->logout();
    registerEmployerWith('77071112255', 'hr@romashka.kz')->assertSessionHasNoErrors();
    auth()->logout();

    expect(User::query()->where('phone', '77071112255')->value('email'))->toBe('hr@romashka.kz');

    registerEmployerWith('77071112266', 'hr@romashka.kz')->assertSessionHasErrors('email');
    expect(User::query()->where('phone', '77071112266')->exists())->toBeFalse();
});

test('a profile without an email can be saved; a real one can be added and stays unique', function (Roles $role) {
    User::factory()->role(Roles::EMPLOYER)->create(['email' => 'taken@example.com']);
    $user = User::factory()->role($role)->create(['email' => User::NO_EMAIL]);
    $payload = fn (string $email) => [
        'role_id' => $role->value,
        'name' => 'Новое имя',
        'email' => $email,
        'description' => str_repeat('Описание компании для профиля. ', 3),
        'date_of_birth' => '1995-05-05',
    ];

    // Раньше падало «почта уже занята»: заглушка общая у тысяч пользователей.
    $this->actingAs($user)->post('/update', $payload(User::NO_EMAIL))->assertSessionHasNoErrors()->assertRedirect('/profile');
    $this->actingAs($user)->post('/update', $payload(''))->assertSessionHasNoErrors();
    expect($user->fresh())->name->toBe('Новое имя')->email->toBe(User::NO_EMAIL);

    $this->actingAs($user)->post('/update', $payload('taken@example.com'))->assertSessionHasErrors('email');
    $this->actingAs($user)->post('/update', $payload('mine@example.com'))->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('mine@example.com');
})->with([
    'employer' => [Roles::EMPLOYER],
    'job seeker' => [Roles::EMPLOYEE],
]);

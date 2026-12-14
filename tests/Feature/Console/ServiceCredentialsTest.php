<?php

use Illuminate\Support\Facades\Http;

// Ключи и вебхуки — только в .env сервера; без ключа fix-gender не ходит в API.

test('fix-gender stops with a clear error when its API key is not configured', function () {
    config()->set('services.gender.key1', null);
    Http::fake();

    $this->artisan('app:fix-gender', ['arg' => 1])
        ->expectsOutputToContain('Не задан GENDER_API_KEY_1')
        ->assertFailed();

    Http::assertNothingSent();
});

test('no credential has a hardcoded default in the config', function (string $variable) {
    // Репозиторий был публичным: вебхук Bitrix и ключи Gender API лежали здесь как дефолты env().
    $config = file_get_contents(config_path('services.php'));

    expect($config)->not->toMatch("/env\\('{$variable}',/");
})->with(['BITRIX_URI', 'SMSC_LOGIN', 'SMSC_PSW', 'GENDER_API_KEY_1', 'GENDER_API_KEY_2', 'GENDER_API_KEY_3']);

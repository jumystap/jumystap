<?php

use Illuminate\Support\Facades\Http;

// Ключи Gender API — только в .env (репозиторий публичный); без ключа команда не ходит в API.

test('fix-gender stops with a clear error when its API key is not configured', function () {
    config()->set('services.gender.key1', null);
    Http::fake();

    $this->artisan('app:fix-gender', ['arg' => 1])
        ->expectsOutputToContain('Не задан GENDER_API_KEY_1')
        ->assertFailed();

    Http::assertNothingSent();
});

test('no Gender API key is hardcoded as a config default', function () {
    $config = file_get_contents(config_path('services.php'));

    expect($config)->not->toMatch("/env\\('GENDER_API_KEY_\\d',\\s*'[^']+'\\)/");
});

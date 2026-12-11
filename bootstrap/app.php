<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\BlockedUserLogout::class,
            \App\Http\Middleware\TrackVisits::class,
            \App\Http\Middleware\MonitorSlowRequests::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'telegram/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Бот обнаружения ошибок: каждое необработанное исключение (ошибка 500, упавшая
        // команда или задача) — инцидент в Telegram. 404/419/валидация сюда не попадают:
        // Laravel их не репортит. Стандартное логирование при этом сохраняется.
        $exceptions->report(function (Throwable $exception) {
            app(\App\Services\Monitoring\IncidentService::class)->reportException($exception);
        });
    })->create();

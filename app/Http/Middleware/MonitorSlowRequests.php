<?php

namespace App\Http\Middleware;

use App\Services\Monitoring\ActivityMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Замер времени ответа для бота мониторинга. Быстрые запросы ничего не пишут —
 * счётчик в кэше трогают только ответы дольше monitoring.slow_requests.threshold_ms.
 */
class MonitorSlowRequests
{
    public function __construct(private ActivityMonitor $activityMonitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        // LARAVEL_START (public/index.php) учитывает и загрузку фреймворка; без него — от этой точки.
        $startedAt = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        $response = $next($request);

        // Выгрузки по определению долгие.
        if (str_ends_with((string) $request->route()?->getName(), '.export')) {
            return $response;
        }

        $milliseconds = (int) ((microtime(true) - $startedAt) * 1000);

        if ($milliseconds >= config('monitoring.slow_requests.threshold_ms')) {
            $this->activityMonitor->slowRequest($request, $milliseconds);
        }

        return $response;
    }
}

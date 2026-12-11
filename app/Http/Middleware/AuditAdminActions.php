<?php

namespace App\Http\Middleware;

use App\Services\Monitoring\AdminMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Журнал действий в админке: все изменения и просмотр чувствительных страниц
 * (monitoring.admin.audited_reads). Обычные GET-просмотры списков не пишутся.
 */
class AuditAdminActions
{
    public function __construct(private AdminMonitor $adminMonitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() || in_array($request->route()?->getName(), config('monitoring.admin.audited_reads'), true)) {
            $this->adminMonitor->record($request, $response->getStatusCode());
        }

        return $response;
    }
}

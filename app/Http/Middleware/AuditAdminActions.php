<?php

namespace App\Http\Middleware;

use App\Services\Monitoring\AdminMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Журнал действий в админке: все изменения и просмотр чувствительных страниц
 * (monitoring.admin.audited_reads, user_data_reads). Обычные GET-просмотры списков не пишутся, но IP
 * любого запроса раз в сутки сверяется с историей админа.
 */
class AuditAdminActions
{
    public function __construct(private AdminMonitor $adminMonitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->adminMonitor->seen($request);

        $audited = [...config('monitoring.admin.audited_reads'), ...config('monitoring.admin.user_data_reads')];

        if (! $request->isMethodSafe() || in_array($request->route()?->getName(), $audited, true)) {
            $this->adminMonitor->record($request, $response->getStatusCode());
        }

        return $response;
    }
}

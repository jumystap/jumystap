<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Roles;
use App\Http\Controllers\Controller;
use App\Services\Monitoring\AdminMonitor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private AdminMonitor $adminMonitor) {}

    public function index(Request $request): View
    {
        // Журнал — для админов: модераторы в нём сами и записаны.
        abort_unless($request->user()->hasRole(Roles::ADMIN), 403);

        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:128'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        return view('admin.audit-log.index', [
            'actions' => $this->adminMonitor->paginateForAdmin($filters),
            'filters' => $filters,
        ]);
    }
}

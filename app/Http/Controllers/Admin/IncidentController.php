<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Services\Monitoring\IncidentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IncidentController extends Controller
{
    public function __construct(private IncidentService $incidentService) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(IncidentStatus::class)],
            'severity' => ['nullable', Rule::enum(IncidentSeverity::class)],
        ]);

        return view('admin.incidents.index', [
            'incidents' => $this->incidentService->paginateForAdmin($filters),
            'openBySeverity' => $this->incidentService->countOpenBySeverity(),
            'filters' => $filters,
        ]);
    }

    public function updateStatus(Request $request, Incident $incident): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([IncidentStatus::IN_PROGRESS->value, IncidentStatus::RESOLVED->value])],
        ]);

        $changed = $this->incidentService->changeStatus(
            $incident,
            IncidentStatus::from($validated['status']),
            $request->user()->name.' (админка)'
        );

        $changed
            ? session()->flash('success', 'Статус инцидента #'.$incident->id.' обновлён')
            : session()->flash('error', 'Инцидент #'.$incident->id.' уже: '.mb_strtolower($incident->status->label()));

        return redirect()->back();
    }
}

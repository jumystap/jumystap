<?php

namespace App\Repositories;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class IncidentRepository
{
    public function findOpenByFingerprint(string $fingerprint): ?Incident
    {
        return Incident::query()->open()->where('fingerprint', $fingerprint)->latest('id')->first();
    }

    public function create(array $data): Incident
    {
        return Incident::query()->create($data);
    }

    public function update(Incident $incident, array $data): void
    {
        $incident->update($data);
    }

    public function registerOccurrence(Incident $incident, CarbonInterface $seenAt): void
    {
        // Атомарно: параллельные запросы с одной и той же ошибкой не теряют повторы.
        Incident::query()->whereKey($incident->id)->increment('occurrences', 1, ['last_seen_at' => $seenAt]);
        $incident->refresh();
    }

    /**
     * Открытые инциденты, по которым пора напомнить: для каждой критичности — свой интервал.
     */
    public function dueForReminder(CarbonInterface $now): Collection
    {
        $due = collect();

        foreach (IncidentSeverity::cases() as $severity) {
            $minutes = $severity->reminderMinutes();

            if (! $minutes) {
                continue;
            }

            $due = $due->merge(
                Incident::query()
                    ->open()
                    ->where('severity', $severity->value)
                    ->where('last_notified_at', '<=', $now->copy()->subMinutes($minutes))
                    ->get()
            );
        }

        return $due;
    }

    public function detectedBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Incident::query()->whereBetween('first_seen_at', [$from, $to])->get();
    }

    public function resolvedBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Incident::query()
            ->where('status', IncidentStatus::RESOLVED->value)
            ->whereBetween('resolved_at', [$from, $to])
            ->get();
    }

    public function getOpen(): Collection
    {
        return Incident::query()->open()->orderBy('first_seen_at')->get();
    }

    public function paginateForAdmin(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        return Incident::query()
            ->with('user:id,name')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->orderByRaw("FIELD(status, 'detected', 'in_progress', 'resolved')")
            ->latest('last_seen_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function countOpenBySeverity(): array
    {
        return Incident::query()
            ->open()
            ->selectRaw('severity, COUNT(*) AS total')
            ->groupBy('severity')
            ->pluck('total', 'severity')
            ->all();
    }
}

<?php

namespace App\Repositories;

use App\Models\AdminAction;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AdminActionRepository
{
    public function create(array $data): AdminAction
    {
        return AdminAction::query()->create($data);
    }

    public function existsForUser(int $userId): bool
    {
        return AdminAction::query()->where('user_id', $userId)->exists();
    }

    public function userHasIpSince(int $userId, string $ip, CarbonInterface $since): bool
    {
        return AdminAction::query()
            ->where('user_id', $userId)
            ->where('ip', $ip)
            ->where('created_at', '>=', $since)
            ->exists();
    }

    public function countDestructiveSince(int $userId, CarbonInterface $since): int
    {
        return AdminAction::query()
            ->where('user_id', $userId)
            ->where('created_at', '>=', $since)
            // Отметка «админ на этом IP» пишется с методом запроса, на котором её сделали.
            ->where('action', '!=', 'admin.session')
            ->where(fn (Builder $query) => $this->whereDestructive($query))
            ->count();
    }

    public function countActionSince(int $userId, string $action, CarbonInterface $since): int
    {
        return AdminAction::query()
            ->where('user_id', $userId)
            ->where('action', $action)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function countActionsSince(int $userId, array $actions, CarbonInterface $since): int
    {
        return AdminAction::query()
            ->where('user_id', $userId)
            ->whereIn('action', $actions)
            ->where('created_at', '>=', $since)
            ->count();
    }

    /**
     * Удаления, отклонения и массовые действия.
     */
    public function whereDestructive(Builder $query): Builder
    {
        return $query->where('method', 'DELETE')
            ->orWhere('action', 'like', '%.destroy')
            ->orWhere('action', 'like', '%.bulk-action')
            ->orWhere('action', 'like', '%.reject');
    }

    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        return AdminAction::query()
            ->with('user:id,name,role_id')
            ->when($filters['user_id'] ?? null, fn (Builder $query, $userId) => $query->where('user_id', $userId))
            ->when($filters['action'] ?? null, fn (Builder $query, $action) => $query->where('action', 'like', '%'.$action.'%'))
            ->when($filters['start_date'] ?? null, fn (Builder $query, $date) => $query->where('created_at', '>=', $date))
            ->when($filters['end_date'] ?? null, fn (Builder $query, $date) => $query->where('created_at', '<=', $date))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();
    }
}

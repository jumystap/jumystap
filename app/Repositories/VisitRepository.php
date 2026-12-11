<?php

namespace App\Repositories;

use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Запросы бота мониторинга к visits. Таблица большая и без индекса по created_at,
 * поэтому окно задаём диапазоном первичного ключа.
 */
class VisitRepository
{
    public function maxId(): int
    {
        return (int) Visit::query()->max('id');
    }

    /**
     * Время первого визита после $id: id идут с пропусками (откаты транзакций, удаления).
     */
    public function firstCreatedAtAfter(int $id): ?Carbon
    {
        $createdAt = Visit::query()->where('id', '>', $id)->orderBy('id')->value('created_at');

        return $createdAt ? Carbon::parse($createdAt) : null;
    }

    /**
     * @return Collection<int, object{user_id: int, total: int}>
     */
    public function busyUsersBetween(int $afterId, int $toId, int $minRequests): Collection
    {
        return Visit::query()
            ->whereBetween('id', [$afterId + 1, $toId])
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) >= ?', [$minRequests])
            ->selectRaw('user_id, COUNT(*) AS total')
            ->toBase()
            ->get();
    }

    /**
     * @return Collection<int, object{ip_address: string, total: int}>
     */
    public function busyGuestIpsBetween(int $afterId, int $toId, int $minRequests): Collection
    {
        return Visit::query()
            ->whereBetween('id', [$afterId + 1, $toId])
            ->whereNull('user_id')
            ->whereNotNull('ip_address')
            ->groupBy('ip_address')
            ->havingRaw('COUNT(*) >= ?', [$minRequests])
            ->selectRaw('ip_address, COUNT(*) AS total')
            ->toBase()
            ->get();
    }

    /**
     * Самые частые адреса пользователя (или IP) в диапазоне — чтобы было видно, что он делал.
     */
    public function topUrlsBetween(int $afterId, int $toId, ?int $userId, ?string $ip, int $limit = 3): Collection
    {
        return Visit::query()
            ->whereBetween('id', [$afterId + 1, $toId])
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->when($ip, fn ($query) => $query->whereNull('user_id')->where('ip_address', $ip))
            ->groupBy('url')
            ->orderByRaw('COUNT(*) DESC')
            ->limit($limit)
            ->selectRaw('url, COUNT(*) AS total')
            ->toBase()
            ->get();
    }
}

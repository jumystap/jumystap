<?php

namespace App\Repositories;

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\Specialization;
use App\Models\Favorite;
use App\Models\Response;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AnnouncementRepository
{
    private const PAYMENT_TYPE_ALIASES = [
        'daily' => 'Ежедневная оплата',
        'weekly' => 'Еженедельная оплата',
        'monthly' => 'Ежемесячная оплата',
        'ежедневная оплата' => 'Ежедневная оплата',
        'еженедельная оплата' => 'Еженедельная оплата',
        'ежемесячная оплата' => 'Ежемесячная оплата',
    ];

    public function getAllActiveAnnouncements(?array $filters = null)
    {
        $query = Announcement::query()
            ->recentActive()
            ->select([
                'id',
                'title',
                'city',
                'salary_type',
                'cost',
                'cost_min',
                'cost_max',
                'payment_type',
                'experience',
                'work_time',
                'is_permanent',
                'is_top',
                'is_urgent',
                'updated_at',
                'published_at',
            ]);

        if (!empty($filters['searchKeyword'])) {
            $keyword = $filters['searchKeyword'];

            $query->where(function ($query) use ($keyword) {
                $query->where('title', 'LIKE', "%{$keyword}%")
                    ->orWhere('description', 'LIKE', "%{$keyword}%")
                    ->orWhereHas('user', function ($query) use ($keyword) {
                        $query->where('name', 'LIKE', "%{$keyword}%");
                    });
            });
        }

        if (!empty($filters['specializations'])) {
            $query->whereIn('specialization_id', $filters['specializations']);
        } else {
            if (!empty($filters['specializationCategories'])) {
                $specializationIds = Specialization::where('category_id', $filters['specializationCategories'])->get()->pluck('id')->toArray();
                $query->whereIn('specialization_id', $specializationIds);
            }
        }


        // Filter by city
        if (!empty($filters['city'])) {
            $query->where('city', $filters['city']);
        }

        // Filter by salary value, including exact salaries and salary ranges.
        if (isset($filters['minSalary']) && $filters['minSalary'] !== '' && is_numeric($filters['minSalary'])) {
            $salary = (int) $filters['minSalary'];

            $query->where(function ($query) use ($salary) {
                $query->where('cost', '>=', $salary)
                    ->orWhere(function ($query) use ($salary) {
                        $query->whereNotNull('cost_min')
                            ->whereNotNull('cost_max')
                            ->where('cost_min', '<=', $salary)
                            ->where('cost_max', '>=', $salary);
                    })
                    ->orWhere(function ($query) use ($salary) {
                        $query->whereNotNull('cost_min')
                            ->whereNull('cost_max')
                            ->where('cost_min', '<=', $salary);
                    })
                    ->orWhere(function ($query) use ($salary) {
                        $query->whereNull('cost_min')
                            ->whereNotNull('cost_max')
                            ->where('cost_max', '>=', $salary);
                    });
            });
        }

        // Filter announcements with a salary
        if ($this->filterIsEnabled($filters['isSalary'] ?? false)) {
            $query->where('salary_type', '!=', 'undefined');
        }

        if ($this->filterIsEnabled($filters['noExperience'] ?? false)) {
            $query->where('experience', 'Без опыта работы');
        }

        if ($this->filterIsEnabled($filters['isPermanent'] ?? false)) {
            $query->where('is_permanent', true);
        }

        if ($this->filterIsEnabled($filters['isRemote'] ?? false)) {
            $query->remote();
        }

        if (!empty($filters['paymentType'])) {
            $paymentType = $this->normalizePaymentType($filters['paymentType']);

            if ($paymentType !== null) {
                $query->where('payment_type', $paymentType);
            }
        }

        // Filter by publication time
        if (!empty($filters['publicTime'])) {
            $query->where('created_at', '>=', $filters['publicTime']);
        }

        if ($this->filterIsEnabled($filters['updatedLast30Days'] ?? false)) {
            $query->where('updated_at', '>=', now()->subDays(30));
        }

        $this->applyAnnouncementSort($query, $filters['sort'] ?? null);

        return $query->paginate(10);
    }

    public function getFeaturedActiveAnnouncement(string $paymentStatus, ?int $excludeId = null): ?Announcement
    {
        return Announcement::query()
            ->recentActive()
            ->select([
                'id',
                'title',
                'description',
                'salary_type',
                'cost',
                'cost_min',
                'cost_max',
                'payment_status',
                'published_at',
            ])
            ->where('payment_status', $paymentStatus)
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->orderByDesc('published_at')
            ->first();
    }

    public function suggestAnnouncements(string $keyword, int $limit = 8): array
    {
        $like = '%' . $keyword . '%';

        $titles = Announcement::query()
            ->recentActive()
            ->where('title', 'LIKE', $like)
            ->orderBy('title')
            ->distinct()
            ->limit($limit)
            ->pluck('title')
            ->map(fn ($title) => ['type' => 'vacancy', 'value' => $title]);

        $employers = Announcement::query()
            ->recentActive()
            ->join('users', 'users.id', '=', 'announcements.user_id')
            ->where('users.name', 'LIKE', $like)
            ->orderBy('users.name')
            ->distinct()
            ->limit($limit)
            ->pluck('users.name')
            ->map(fn ($name) => ['type' => 'employer', 'value' => $name]);

        return $titles->concat($employers)->take($limit)->values()->all();
    }

    public function getAllActiveAnnouncementsWithout(int $id, int $specializationId)
    {
        $query = Announcement::query()
            ->active()
            ->select([
                'id',
                'title',
                'city',
                'salary_type',
                'cost',
                'cost_min',
                'cost_max',
                'work_time',
                'is_permanent',
                'published_at',
                'updated_at',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->where('id', '!=', $id)
            ->where('specialization_id', $specializationId);

        return $query->limit(6)->get();
    }

    public function getAllActiveAnnouncementsByIds(array $ids): LengthAwarePaginator
    {
        return Announcement::query()
            ->active()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->with('user:id,name')
            ->whereIn('id', $ids)
            ->paginate(10);
    }

    /**
     * Поднять наверх ленты N самых "залежавшихся" промо-объявлений
     * (ТОП / срочно / постоянные), обновив updated_at и published_at.
     * Статус не меняется — объявление остаётся ACTIVE (без повторной модерации).
     */
    public function republishOldestPromoted(int $limit = 5): int
    {
        $ids = Announcement::query()
            ->active()
            ->where(function ($query) {
                $query->where('is_top', true)
                    ->orWhere('is_urgent', true)
                    ->orWhere('is_permanent', true); // убрать эту строку, если поднимать только ТОП+срочно
            })
            ->orderBy('updated_at')
            ->limit($limit)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return Announcement::query()
            ->whereIn('id', $ids)
            ->update([
                'published_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Выкладывает вакансии, чьё время отложенной публикации наступило. По одной через модель,
     * чтобы AnnouncementObserver записал смену статуса в историю.
     */
    public function publishDueScheduled(): int
    {
        $published = 0;

        Announcement::query()
            ->where('status', AnnouncementStatus::ON_MODERATION->value)
            ->where('publish_at', '<=', now())
            // Блокировка архивирует только активные вакансии, отложенная ждёт как «на модерации» —
            // не выкладываем её за заблокированного или удалённого (whereHas пропускает trashed) автора.
            ->whereHas('user', fn ($query) => $query->where('is_blocked', false))
            // По id, а не страницами: опубликованные выпадают из выборки и сдвигали бы смещение.
            ->lazyById()
            ->each(function (Announcement $announcement) use (&$published) {
                $announcement->update([
                    'status' => AnnouncementStatus::ACTIVE->value,
                    'published_at' => now(),
                    'publish_at' => null,
                ]);
                $published++;
            });

        return $published;
    }

    public function getAnnouncementById($id): ?Announcement
    {
        $announcement = Announcement::query()
            ->where('id', $id)
            ->with([
                'user:id,name,description',
                'specialization:id,name_ru,name_kz',
                'address:id,announcement_id,adress,latitude,longitude',
                'conditions:id,announcement_id,condition',
                'requirements:id,announcement_id,requirement',
                'responsibilities:id,announcement_id,responsibility',
            ])
            ->withCount('responses')
            ->first();

        if ($announcement) {
            $is_favorite                  = Auth::check() && Favorite::where('user_id', Auth::id())->where('announcement_id', $announcement->id)->exists();
            $announcement->is_favorite    = $is_favorite;
        }

        return $announcement;
    }

    public function createAnnouncement(array $data): Announcement
    {
        return Announcement::query()->create($data);
    }

    public function getActiveAnnouncementForResponse(int $announcementId): Announcement
    {
        return Announcement::query()
            ->active()
            ->with('user:id,phone')
            ->findOrFail($announcementId);
    }

    public function countResponsesSince(int $employeeId, CarbonInterface $since): int
    {
        return Response::query()
            ->where('employee_id', $employeeId)
            ->whereNotNull('announcement_id')
            ->where('created_at', '>', $since)
            ->count();
    }

    public function hasResponseSince(int $employeeId, int $announcementId, CarbonInterface $since): bool
    {
        return Response::query()
            ->where('employee_id', $employeeId)
            ->where('announcement_id', $announcementId)
            ->where('created_at', '>', $since)
            ->exists();
    }

    public function oldestResponseSince(int $employeeId, CarbonInterface $since): ?CarbonInterface
    {
        $createdAt = Response::query()
            ->where('employee_id', $employeeId)
            ->whereNotNull('announcement_id')
            ->where('created_at', '>', $since)
            ->min('created_at');

        return $createdAt ? now()->parse($createdAt) : null;
    }

    public function createResponse(int $employeeId, int $announcementId): Response
    {
        return Response::query()->create([
            'employee_id' => $employeeId,
            'announcement_id' => $announcementId,
        ]);
    }

    public function updateAnnouncement($id, array $data): bool
    {
        $announcement = Announcement::findOrFail($id);
        return $announcement->update($data);
    }

    public function deleteAnnouncement($id): bool
    {
        $announcement = Announcement::findOrFail($id);

        // Отклики сохраняются: удаление вакансии не должно освобождать суточный лимит.
        return $announcement->delete();
    }

    public function existsByIdAndUserId(int $id, int $userId): bool
    {
        return Announcement::query()
            ->where(['id' => $id, 'user_id' => $userId])
            ->exists();
    }

    private function normalizePaymentType(mixed $paymentType): ?string
    {
        if (is_array($paymentType)) {
            return null;
        }

        $paymentType = trim((string) $paymentType);
        $normalizedKey = (string) Str::of($paymentType)->lower();

        return self::PAYMENT_TYPE_ALIASES[$normalizedKey] ?? null;
    }

    private function filterIsEnabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (!is_string($value)) {
            return false;
        }

        return in_array(strtolower($value), ['true', '1', 'on'], true);
    }

    private function applyAnnouncementSort($query, ?string $sort): void
    {
        if ($sort === 'salary_high') {
            $query
                ->orderByRaw('GREATEST(COALESCE(cost, 0), COALESCE(cost_min, 0), COALESCE(cost_max, 0)) DESC')
                ->orderByDesc('updated_at')
                ->orderByDesc('id');

            return;
        }

        $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }
}

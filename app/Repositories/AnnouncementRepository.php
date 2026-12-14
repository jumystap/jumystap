<?php

namespace App\Repositories;

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\AnnouncementAdress;
use App\Models\Specialization;
use App\Models\Favorite;
use App\Models\Response;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AnnouncementRepository
{
    /** Радиусы фильтра «Рядом», км. */
    public const NEARBY_RADII_KM = [1, 3, 5, 10, 25];

    public const NEARBY_DEFAULT_RADIUS_KM = 5;

    /** Сколько меток максимум отдаём на карту. */
    private const NEARBY_POINTS_LIMIT = 300;

    /** Расстояние по сфере в км; привязки: широта точки, широта точки, долгота точки. */
    private const HAVERSINE_KM = '6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(latitude - ?) / 2), 2)'
        .' + COS(RADIANS(?)) * COS(RADIANS(latitude)) * POWER(SIN(RADIANS(longitude - ?) / 2), 2)))';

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

        $this->applyFilters($query, $filters ?? []);

        $nearby = $this->nearbyFilter($filters ?? []);

        if ($nearby) {
            // Расстояние до ближайшего адреса вакансии — для сортировки и подписи «1,2 км».
            $query->addSelect(['distance' => $this->nearestAddressDistance(...$nearby)]);
        }

        // «Рядом» сортирует по расстоянию; явный выбор «по зарплате» остаётся главнее.
        if ($nearby && ($filters['sort'] ?? null) !== 'salary_high') {
            $query->orderBy('distance')->orderByDesc('updated_at')->orderByDesc('id');
        } else {
            $this->applyAnnouncementSort($query, $filters['sort'] ?? null);
        }

        return $query->paginate(10);
    }

    /**
     * Метки для карты «Рядом»: адреса в радиусе у вакансий, прошедших остальные фильтры.
     * Адреса вакансий и так публичны на их страницах.
     *
     * @return array<int, array{id: int, title: string, adress: string, latitude: float, longitude: float}>
     */
    public function getNearbyPoints(array $filters, int $limit = self::NEARBY_POINTS_LIMIT): array
    {
        $nearby = $this->nearbyFilter($filters);

        if (! $nearby) {
            return [];
        }

        $announcements = Announcement::query()->recentActive()->select('announcements.id');
        $this->applyFilters($announcements, $filters);

        return AnnouncementAdress::query()
            ->join('announcements', 'announcements.id', '=', 'announcement_adresses.announcement_id')
            ->whereIn('announcement_adresses.announcement_id', $announcements)
            ->where(fn ($query) => $this->whereWithinRadius($query, 'announcement_adresses', ...$nearby))
            // При обрезке по лимиту на карте остаются ближайшие, а не случайные метки.
            ->orderByRaw($this->haversineKm('announcement_adresses'), [$nearby[0], $nearby[0], $nearby[1]])
            ->limit($limit)
            ->get([
                'announcements.id',
                'announcements.title',
                'announcement_adresses.adress',
                'announcement_adresses.latitude',
                'announcement_adresses.longitude',
            ])
            ->map(fn ($point) => [
                'id' => $point->id,
                'title' => $point->title,
                'adress' => $point->adress,
                'latitude' => (float) $point->latitude,
                'longitude' => (float) $point->longitude,
            ])
            ->all();
    }

    /**
     * Фильтр «Рядом»: точка и радиус из запроса или null, если их нет или они некорректны.
     *
     * @return array{0: float, 1: float, 2: int}|null
     */
    public function nearbyFilter(array $filters): ?array
    {
        $lat = $filters['lat'] ?? null;
        $lng = $filters['lng'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        $radius = (int) ($filters['radius'] ?? self::NEARBY_DEFAULT_RADIUS_KM);

        if (! in_array($radius, self::NEARBY_RADII_KM, true)) {
            $radius = self::NEARBY_DEFAULT_RADIUS_KM;
        }

        return [(float) $lat, (float) $lng, $radius];
    }

    private function applyFilters(Builder $query, array $filters): void
    {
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

        $nearby = $this->nearbyFilter($filters);

        if ($nearby) {
            // Хотя бы один адрес вакансии в радиусе; вакансии без точки на карте не попадают.
            $query->whereExists(function ($exists) use ($nearby) {
                $exists->selectRaw('1')
                    ->from('announcement_adresses')
                    ->whereColumn('announcement_adresses.announcement_id', 'announcements.id');
                $this->whereWithinRadius($exists, 'announcement_adresses', ...$nearby);
            });
        }
    }

    /** Подзапрос: расстояние в км от точки до ближайшего адреса вакансии. */
    private function nearestAddressDistance(float $lat, float $lng, int $radius): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('announcement_adresses')
            ->selectRaw('MIN('.$this->haversineKm('announcement_adresses').')', [$lat, $lat, $lng])
            ->whereColumn('announcement_adresses.announcement_id', 'announcements.id');

        $this->whereWithinRadius($query, 'announcement_adresses', $lat, $lng, $radius);

        return $query;
    }

    /**
     * Адреса не дальше $radius км. Сначала грубая рамка по широте/долготе — она отсекает
     * почти всё без тригонометрии, — затем точное расстояние по формуле гаверсинусов.
     */
    private function whereWithinRadius($query, string $table, float $lat, float $lng, int $radius): void
    {
        $latDelta = $radius / 111.0;
        $lngDelta = $radius / (111.0 * max(cos(deg2rad($lat)), 0.01));

        $query->whereNotNull("{$table}.latitude")
            ->whereNotNull("{$table}.longitude")
            ->whereBetween("{$table}.latitude", [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween("{$table}.longitude", [$lng - $lngDelta, $lng + $lngDelta])
            ->whereRaw($this->haversineKm($table).' <= ?', [$lat, $lat, $lng, $radius]);
    }

    /** Формула расстояния с колонками $table; привязки: широта, широта, долгота точки. */
    private function haversineKm(string $table): string
    {
        return str_replace(['latitude', 'longitude'], ["{$table}.latitude", "{$table}.longitude"], self::HAVERSINE_KM);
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

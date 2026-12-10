<?php

namespace App\Services;

use App\Models\ApplicationCourse;
use App\Repositories\ApplicationCourseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApplicationCourseService
{
    /**
     * Список меняется только из админки, поэтому кэш бессрочный: любое изменение через этот
     * сервис сбрасывает его само, а кнопка «Сбросить кэш» нужна на случай правки мимо админки.
     */
    public const CACHE_KEY = 'application_courses.active';

    public function __construct(private ApplicationCourseRepository $applicationCourseRepository) {}

    /**
     * Активные курсы для модалки заявки. Отдаём оба названия: язык на сайте переключается без
     * перезагрузки, и фронт сам выбирает нужное.
     *
     * @return array<int, array{id: int, name_ru: string, name_kz: string}>
     */
    public function getActiveForApplication(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => $this->loadActive());
        } catch (Throwable $exception) {
            // Без кэша список всё равно нужен — как у Setting::get, отдаём его из базы.
            Log::warning('Application courses cache is unavailable.', ['exception' => $exception::class]);

            return $this->loadActive();
        }
    }

    public function paginateForAdmin(): LengthAwarePaginator
    {
        return $this->applicationCourseRepository->paginateForAdmin();
    }

    public function create(array $data): ApplicationCourse
    {
        $course = $this->applicationCourseRepository->create($data);
        $this->clearCache();

        return $course;
    }

    public function update(ApplicationCourse $course, array $data): void
    {
        $this->applicationCourseRepository->update($course, $data);
        $this->clearCache();
    }

    public function toggle(ApplicationCourse $course): ApplicationCourse
    {
        $this->applicationCourseRepository->update($course, ['is_active' => ! $course->is_active]);
        $this->clearCache();

        return $course;
    }

    public function isCached(): bool
    {
        return Cache::has(self::CACHE_KEY);
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function loadActive(): array
    {
        return $this->applicationCourseRepository->getActive()
            ->map(fn (ApplicationCourse $course) => [
                'id' => $course->id,
                'name_ru' => $course->name_ru,
                'name_kz' => $course->name_kz,
            ])
            ->values()
            ->all();
    }
}

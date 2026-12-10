<?php

namespace App\Repositories;

use App\Models\ApplicationCourse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ApplicationCourseRepository
{
    public function getActive(): Collection
    {
        return ApplicationCourse::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name_ru', 'name_kz']);
    }

    public function paginateForAdmin(int $perPage = 50): LengthAwarePaginator
    {
        return ApplicationCourse::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function create(array $data): ApplicationCourse
    {
        return ApplicationCourse::query()->create($data);
    }

    public function update(ApplicationCourse $course, array $data): bool
    {
        return $course->update($data);
    }
}

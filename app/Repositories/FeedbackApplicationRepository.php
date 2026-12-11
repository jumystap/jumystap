<?php

namespace App\Repositories;

use App\Models\FeedbackApplication;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class FeedbackApplicationRepository
{
    public function create(array $data): FeedbackApplication
    {
        return FeedbackApplication::query()->create($data);
    }

    public function hasDuplicateSince(FeedbackApplication $application, \Carbon\CarbonInterface $since): bool
    {
        return FeedbackApplication::query()
            ->whereKeyNot($application->id)
            ->where('phone', $application->phone)
            ->where('skills', $application->skills)
            ->where('created_at', '>=', $since)
            ->exists();
    }

    public function latestCreatedAt(): ?\Carbon\CarbonInterface
    {
        $latest = FeedbackApplication::query()->max('created_at');

        return $latest ? now()->parse($latest) : null;
    }

    public function paginateForAdmin(int $perPage = 100): LengthAwarePaginator
    {
        return FeedbackApplication::query()
            ->latest('id')
            ->paginate($perPage);
    }
}

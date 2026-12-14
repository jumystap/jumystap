<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AnnouncementArchiveReason;
use App\Enums\AnnouncementStatus;
use App\Enums\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Announcement\AnnouncementUpdateRequest;
use App\Models\Announcement;
use App\Models\City;
use App\Models\Role;
use App\Models\SpecializationCategory;
use App\Services\AnnouncementService;
use Carbon\Carbon;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Throwable;

class AnnouncementController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Factory|View|Application
     */
    public function index(Request $request)
    {
        $search = array_merge([
            'city' => null,
            'specialization_category_id' => null,
            'no_experience' => null,
            'with_salary' => null,
            'is_permanent' => null,
            'is_top' => null,
            'is_urgent' => null,
            'company_name' => null,
            'title' => null,
            'user_id' => null,
            'status' => null,
            'start_date' => null,
            'end_date' => null,
            'recent_active_announcements' => null,
        ], $request->get('search', []));

        if (($search['recent_active_announcements'] ?? null) === 'on') {
            $search['status'] = (string) AnnouncementStatus::ACTIVE->value;
        }

        Session::put('announcements_url', request()->fullUrl());

        return view('admin.announcements.index')
            ->with('announcements', Announcement::search($search)
                ->select('announcements.*')
                ->orderBy('announcements.updated_at', 'DESC')
                ->paginate(100)
                ->appends(request()->query()))
            ->with('roles', Role::query()->whereIn('id', [Roles::COMPANY->value, Roles::EMPLOYER->value])->get())
            ->with('specializationCategories', SpecializationCategory::all())
            ->with('cities', City::orderBy('order_id')->get())
            ->with('statuses', AnnouncementStatus::list())
            ->with('search', $search);
    }

    /**
     * Display archived vacancies with the employer's archiving answer.
     */
    public function archive(Request $request)
    {
        $search = array_merge([
            'company_name' => null,
            'title' => null,
            'archive_reason' => null,
        ], $request->get('search', []));

        $search['status'] = (string) AnnouncementStatus::ARCHIVED->value;

        $announcements = Announcement::search($search)
            ->select('announcements.*')
            ->withCount('responses')
            ->orderByRaw('COALESCE(announcements.archived_at, announcements.updated_at) DESC')
            ->paginate(100)
            ->appends(request()->query());

        return view('admin.announcements.archive')
            ->with('announcements', $announcements)
            ->with('reasons', AnnouncementArchiveReason::list())
            ->with('search', $search);
    }

    public function edit(Announcement $announcement, AnnouncementService $announcementService)
    {
        return view('admin.announcements.edit', compact('announcement'))
            ->with('statuses', AnnouncementStatus::labels())
            ->with('nextMorning', $announcementService->nextMorningPublication());
    }

    /**
     * @throws Throwable
     */
    public function update(AnnouncementUpdateRequest $request, Announcement $announcement): Application|Redirector|RedirectResponse
    {
        $validated = $request->validated();

        if (! empty($validated['publish_at'])) {
            // Принята, но выйдет в назначенное время (app:announcements:publish-scheduled);
            // до тех пор остаётся на модерации.
            $validated['status'] = AnnouncementStatus::ON_MODERATION->value;
            $validated['publish_at'] = Carbon::parse($validated['publish_at']);
        } elseif ((int) $validated['status'] === AnnouncementStatus::ACTIVE->value && (isset($validated['publish']) || $announcement->status->value != AnnouncementStatus::ACTIVE->value)) {
            $validated['published_at'] = now();
        }
        $validated['publish_at'] ??= null;
        $validated['is_top'] = $validated['is_top'] ?? 0;
        $validated['is_urgent'] = $validated['is_urgent'] ?? 0;
        $validated['is_permanent'] = $validated['is_permanent'] ?? 0;

        $updated = $announcement->update($validated);

        throw_unless($updated, new BadRequestException(__('Ошибка при редактировании Вакансии')));

        session()->flash('success', __('Вакансия успешно отредактирована'));

        if ($announcementUrl = session('announcements_url')) {
            return redirect($announcementUrl);
        }

        return redirect()->route('admin.users.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return RedirectResponse
     *
     * @throws Throwable
     */
    public function destroy(Announcement $announcement)
    {
        $deleted = $announcement->delete();
        throw_unless($deleted, new BadRequestException(__('Ошибка при удалении Вакансии')));

        session()->flash('success', __('Вакансия успешно удалена'));

        return redirect()->route('admin.announcements.index');
    }
}

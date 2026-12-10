<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplicationCourse\ApplicationCourseStoreRequest;
use App\Http\Requests\Admin\ApplicationCourse\ApplicationCourseUpdateRequest;
use App\Models\ApplicationCourse;
use App\Services\ApplicationCourseService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ApplicationCourseController extends Controller
{
    public function __construct(private ApplicationCourseService $applicationCourseService) {}

    public function index(): View
    {
        return view('admin.application-courses.index', [
            'courses' => $this->applicationCourseService->paginateForAdmin(),
            'isCached' => $this->applicationCourseService->isCached(),
        ]);
    }

    public function create(): View
    {
        return view('admin.application-courses.create');
    }

    public function store(ApplicationCourseStoreRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $this->applicationCourseService->create($validated);

        session()->flash('success', 'Курс успешно добавлен');

        return redirect()->route('admin.application-courses.index');
    }

    public function edit(ApplicationCourse $applicationCourse): View
    {
        return view('admin.application-courses.edit', ['course' => $applicationCourse]);
    }

    public function update(ApplicationCourseUpdateRequest $request, ApplicationCourse $applicationCourse): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $this->applicationCourseService->update($applicationCourse, $validated);

        session()->flash('success', 'Курс успешно отредактирован');

        return redirect()->route('admin.application-courses.index');
    }

    public function toggle(ApplicationCourse $applicationCourse): RedirectResponse
    {
        $course = $this->applicationCourseService->toggle($applicationCourse);

        session()->flash('success', $course->is_active ? 'Курс показан в заявке' : 'Курс скрыт из заявки');

        return redirect()->route('admin.application-courses.index');
    }

    public function clearCache(): RedirectResponse
    {
        $this->applicationCourseService->clearCache();

        session()->flash('success', 'Кэш курсов сброшен');

        return redirect()->route('admin.application-courses.index');
    }
}

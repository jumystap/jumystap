<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BannerAction;
use App\Enums\BannerTheme;
use App\Enums\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Banner\BannerRequest;
use App\Models\Banner;
use App\Services\BannerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    public function __construct(private BannerService $bannerService) {}

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.banners.index', [
            'banners' => $this->bannerService->paginateForAdmin(),
            'bannerService' => $this->bannerService,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.banners.create', $this->formData());
    }

    public function store(BannerRequest $request): RedirectResponse
    {
        $this->bannerService->create($request->validated(), $request->allFiles());

        session()->flash('success', 'Баннер добавлен');

        return redirect()->route('admin.banners.index');
    }

    public function edit(Request $request, Banner $banner): View
    {
        $this->authorizeAdmin($request);

        return view('admin.banners.edit', ['banner' => $banner] + $this->formData());
    }

    public function update(BannerRequest $request, Banner $banner): RedirectResponse
    {
        $this->bannerService->update($banner, $request->validated(), $request->allFiles(), $request->validated('remove_images') ?? []);

        session()->flash('success', 'Баннер сохранён');

        return redirect()->route('admin.banners.index');
    }

    public function destroy(Request $request, Banner $banner): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->bannerService->delete($banner);

        session()->flash('success', 'Баннер удалён');

        return redirect()->route('admin.banners.index');
    }

    private function formData(): array
    {
        return [
            'actions' => BannerAction::labels(),
            'themes' => BannerTheme::labels(),
            // Цвета тем — для живого предпросмотра в форме (те же, что получит сайт).
            'themePresets' => BannerTheme::presets(),
            'bannerService' => $this->bannerService,
        ];
    }

    /** Баннеры видят все посетители сайта — менять их может только админ, не модератор. */
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(Roles::ADMIN), 403);
    }
}

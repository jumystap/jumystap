<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Setting\ContactsUpdateRequest;
use App\Models\Setting;
use App\Services\SiteContactsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __construct(private SiteContactsService $siteContactsService) {}

    public function index(): View
    {
        return view('admin.settings.index', [
            'maintenanceBanner' => Setting::getBool('maintenance_banner'),
            'contacts' => $this->siteContactsService->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Setting::set('maintenance_banner', $request->boolean('maintenance_banner') ? '1' : '0');

        return redirect()->back()->with('success', 'Настройки успешно сохранены');
    }

    /** Отдельная форма: общая сбросила бы переключатель «Технические работы». */
    public function updateContacts(ContactsUpdateRequest $request): RedirectResponse
    {
        $this->siteContactsService->update($request->validated());

        return redirect()->back()->with('success', 'Контакты сохранены');
    }
}

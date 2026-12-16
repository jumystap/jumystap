<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Services\FooterLinkService;
use App\Services\SiteContactsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => Auth::check() ? [
                    'id' => Auth::id(),
                    'name' => Auth::user()->name,
                    'email' => Auth::user()->email,
                    'role' => Auth::user()->role ?? null, // убедись, что роль загружается
                ] : null,
            ],
            'maintenanceBanner' => fn () => Setting::getBool('maintenance_banner', (bool) config('app.maintenance_banner')),
            // Телефон, почта и соцсети из «Настроек» админки — футер, карточки поддержки, баннеры.
            'contacts' => fn () => app(SiteContactsService::class)->forFrontend(),
            // Строки футера из админки («Ссылки в футере»).
            'footerLinks' => fn () => app(FooterLinkService::class)->forFrontend(),
        ];
    }
}

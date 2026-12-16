<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FooterLinkIcon;
use App\Enums\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FooterLink\FooterLinkRequest;
use App\Models\FooterLink;
use App\Services\FooterLinkService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FooterLinkController extends Controller
{
    public function __construct(private FooterLinkService $footerLinkService) {}

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.footer-links.index', ['links' => $this->footerLinkService->allForAdmin()]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.footer-links.create', $this->formData());
    }

    public function store(FooterLinkRequest $request): RedirectResponse
    {
        $this->footerLinkService->create($request->validated());

        session()->flash('success', 'Ссылка добавлена');

        return redirect()->route('admin.footer-links.index');
    }

    public function edit(Request $request, FooterLink $footerLink): View
    {
        $this->authorizeAdmin($request);

        return view('admin.footer-links.edit', ['link' => $footerLink] + $this->formData());
    }

    public function update(FooterLinkRequest $request, FooterLink $footerLink): RedirectResponse
    {
        $this->footerLinkService->update($footerLink, $request->validated());

        session()->flash('success', 'Ссылка сохранена');

        return redirect()->route('admin.footer-links.index');
    }

    public function destroy(Request $request, FooterLink $footerLink): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->footerLinkService->delete($footerLink);

        session()->flash('success', 'Ссылка удалена');

        return redirect()->route('admin.footer-links.index');
    }

    private function formData(): array
    {
        return [
            'icons' => FooterLinkIcon::labels(),
            'withContactFallback' => FooterLinkIcon::withContactFallback(),
        ];
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(Roles::ADMIN), 403);
    }
}

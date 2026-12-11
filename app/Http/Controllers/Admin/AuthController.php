<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\AdminMonitor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private AdminMonitor $adminMonitor) {}

    public function showLoginForm(): View|Factory|Application
    {
        return view('admin.login');
    }

    public function login(Request $request): mixed
    {
        $request->validate([
            'email' => 'required',
            'password' => 'required',
        ]);

        $credentials = $request->only('email', 'password');
        if (Auth::attempt($credentials)) {
            $this->adminMonitor->loginSucceeded($request, Auth::user());

            return redirect()->intended(route('admin.index'));
        }

        $this->adminMonitor->loginFailed($request);

        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }

    public function logout(): RedirectResponse
    {
        Auth::logout();
        return redirect(route('admin.login'));
    }
}

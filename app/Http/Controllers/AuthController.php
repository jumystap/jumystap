<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use App\Models\User;
use App\Services\VerificationService;

class AuthController extends Controller
{
    public function forgetPassword(): mixed
    {
        return Inertia::render("ForgotPassword");
    }

    public function restorePassword(Request $request, VerificationService $verificationService): mixed
    {
        $request->validate([
            'phone' => 'required|string',
            'password' => 'required|string',
            'verificationCode' => 'required|string',
        ]);

        $user = User::where('phone', $request->phone)->first();

        if (!$user) {
            return redirect()->back()->withErrors(['phone' => 'Phone number not found']);
        }

        // Пароль меняется только по коду из SMS, подтверждённому на /api/verify-code. Раньше
        // код проверял лишь браузер, и этот запрос менял пароль любого номера.
        if (! $verificationService->consume(VerificationService::normalizePhone($user->phone), 'forgot', $request->input('verificationCode'))) {
            return redirect()->back()->withErrors(['verificationCode' => trans('verification.error')]);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        Auth::login($user);

        return redirect('/profile');
    }
}

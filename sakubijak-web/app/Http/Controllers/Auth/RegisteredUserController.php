<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\ApiOtpService;
use App\Services\CaptchaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(CaptchaService $captcha): View
    {
        return view('auth.register', ['captcha' => $captcha->create()]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(
        Request $request,
        ApiOtpService $otpService,
        CaptchaService $captcha,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', new StrongPassword],
            'captcha_id' => ['required', 'string', 'max:64'],
            'captcha_answer' => ['required', 'integer', 'min:0', 'max:18'],
        ]);

        if (! $captcha->verify($validated['captcha_id'], (string) $validated['captcha_answer'])) {
            return back()->withInput($request->only('name', 'email'))
                ->withErrors(['captcha_answer' => 'CAPTCHA salah atau sudah kedaluwarsa. Coba lagi.']);
        }

        try {
            $otpService->start($validated['name'], $validated['email'], $validated['password']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput($request->only('name', 'email'))
                ->withErrors(['email' => 'OTP gagal dikirim. Periksa konfigurasi email lalu coba lagi.']);
        }

        $request->session()->put('registration_pending_email', strtolower($validated['email']));

        return redirect()->route('login.otp');
    }
}

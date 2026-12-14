<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\ApiOtpService;
use App\Services\CaptchaService;
use App\Services\LoginOtpService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(CaptchaService $captcha): View
    {
        return view('auth.login', ['captcha' => $captcha->create()]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, CaptchaService $captcha): RedirectResponse
    {
        if (! $captcha->verify(
            $request->input('captcha_id'),
            (string) $request->input('captcha_answer'),
        )) {
            return back()->withInput($request->only('email'))
                ->withErrors(['captcha_answer' => 'Jawaban CAPTCHA salah atau sudah kedaluwarsa.']);
        }

        $request->authenticate();
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function showOtp(Request $request, ApiOtpService $registrationOtpService): View|RedirectResponse
    {
        $registrationEmail = $request->session()->get('registration_pending_email');

        if ($registrationEmail && $registrationOtpService->hasPending($registrationEmail)) {
            return view('auth.otp', ['email' => $registrationEmail]);
        }

        if ($registrationEmail) {
            $request->session()->forget('registration_pending_email');
        }

        $challenge = $request->session()->get('login_otp');

        if (! $challenge || $challenge['expires_at'] < now()->timestamp) {
            $request->session()->forget('login_otp');

            return redirect()->route('login')->with('error', 'Kode OTP sudah tidak berlaku. Silakan masuk kembali.');
        }

        return view('auth.otp', ['email' => $challenge['email']]);
    }

    public function verifyOtp(Request $request, LoginOtpService $otpService, ApiOtpService $registrationOtpService): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $registrationEmail = $request->session()->get('registration_pending_email');

        if ($registrationEmail) {
            $user = $registrationOtpService->verify($registrationEmail, $validated['otp']);

            if (! $user) {
                throw ValidationException::withMessages([
                    'otp' => 'Kode OTP salah atau kedaluwarsa. Anda dapat meminta kode baru.',
                ]);
            }

            event(new Registered($user));
            $request->session()->forget('registration_pending_email');
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard', absolute: false));
        }

        $user = $otpService->verify($validated['otp']);

        if (! $user) {
            if (! $request->session()->has('login_otp')) {
                return redirect()->route('login')->with('error', 'Kode OTP sudah tidak berlaku. Silakan masuk kembali.');
            }

            throw ValidationException::withMessages([
                'otp' => 'Kode OTP salah. Periksa kembali kode yang dikirim ke email Anda.',
            ]);
        }

        $remember = (bool) $request->session()->get('login_otp_remember', false);
        Auth::guard('web')->login($user, $remember);
        $request->session()->forget('login_otp_remember');
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function resendOtp(Request $request, LoginOtpService $otpService, ApiOtpService $registrationOtpService): RedirectResponse
    {
        $registrationEmail = $request->session()->get('registration_pending_email');

        if ($registrationEmail) {
            try {
                if ($registrationOtpService->resend($registrationEmail)) {
                    return redirect()->route('login.otp')->with('status', 'Kode OTP baru telah dikirim ke email Anda.');
                }
            } catch (Throwable $exception) {
                report($exception);

                return redirect()->route('login.otp')->withErrors([
                    'otp' => 'OTP gagal dikirim. Periksa konfigurasi email lalu coba lagi.',
                ]);
            }

            $request->session()->forget('registration_pending_email');

            return redirect()->route('register')->with('error', 'Data pendaftaran tidak ditemukan. Silakan daftar kembali.');
        }

        $challenge = $request->session()->get('login_otp');
        $user = $challenge ? User::find($challenge['user_id']) : null;

        if (! $user) {
            $request->session()->forget(['login_otp', 'login_otp_remember']);

            return redirect()->route('login')->with('error', 'Silakan masuk kembali untuk meminta kode OTP.');
        }

        $otpService->send($user, (bool) $request->session()->get('login_otp_remember', false));

        return redirect()->route('login.otp')->with('status', 'Kode OTP baru telah dikirim ke email Anda.');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}

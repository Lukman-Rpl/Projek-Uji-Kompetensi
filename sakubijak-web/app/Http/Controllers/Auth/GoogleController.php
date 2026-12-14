<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleLoginConfirmationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleController extends Controller
{
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(GoogleLoginConfirmationService $confirmationService)
    {
        try {
            $googleUser = Socialite::driver('google')->user();
            $email = strtolower((string) $googleUser->getEmail());

            if ($email === '') {
                throw new \RuntimeException('Google account did not provide an email address.');
            }

            $user = User::where('google_id', $googleUser->id)
                        ->orWhere('email', $email)
                        ->first();

            if ($user) {
                if (! $user->google_id) {
                    $user->update(['google_id' => $googleUser->id]);
                }
            } else {
                $user = User::create([
                    'name' => $googleUser->getName() ?: 'Google User',
                    'email' => $email,
                    'google_id' => $googleUser->id,
                    'password' => Hash::make(Str::random(32)),
                ]);
            }

            $confirmationService->start($user, 'web');

            return redirect()->route('login')
                ->with('status', 'Email konfirmasi login telah dikirim. Klik “Ya, ini saya” untuk melanjutkan.');

        } catch (Throwable $e) {
            Log::error('Google OAuth login failed.', [
                'exception' => get_class($e),
            ]);

            return redirect()->route('login')->with('error', 'Gagal login menggunakan Google. Silakan coba lagi.');
        }
    }

    public function showConfirmation(
        string $requestId,
        string $token,
        GoogleLoginConfirmationService $confirmationService,
    ) {
        $confirmation = $confirmationService->inspect($requestId, $token);

        if (! $confirmation) {
            return redirect()->route('login')
                ->with('error', 'Tautan konfirmasi tidak valid atau sudah kedaluwarsa.');
        }

        return view('auth.google-login-confirmation', compact('confirmation', 'requestId', 'token'));
    }

    public function confirm(
        string $requestId,
        string $token,
        GoogleLoginConfirmationService $confirmationService,
    ) {
        try {
            $confirmation = $confirmationService->confirm($requestId, $token);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('login')
                ->with('error', 'Konfirmasi login gagal. Silakan coba lagi.');
        }

        if (! $confirmation) {
            return redirect()->route('login')
                ->with('error', 'Tautan konfirmasi tidak valid atau sudah kedaluwarsa.');
        }

        if ($confirmation['channel'] === 'web') {
            Auth::guard('web')->login($confirmation['user']);
            request()->session()->regenerate();

            return redirect()->intended(route('dashboard', absolute: false));
        }

        return view('auth.google-login-confirmation', compact('confirmation', 'requestId', 'token'));
    }
}
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Rules\StrongPassword;
use App\Services\ApiOtpService;
use App\Services\CaptchaService;
use App\Services\GoogleLoginConfirmationService;
use App\Services\PasswordResetOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\PendingRegistration;
use App\Models\User;
use Google_Client;
use Illuminate\Support\Str;
use Throwable;

class AuthApiController extends Controller
{
    public function forgotPassword(
        Request $request,
        PasswordResetOtpService $otpService,
        CaptchaService $captcha,
    )
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        if ($retryAfter = $otpService->retryAfter($validated['email'])) {
            return $this->otpLockedResponse($retryAfter);
        }

        try {
            $otpService->send(strtolower($validated['email']));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'otp_delivery_failed',
                'message' => 'Email OTP gagal dikirim. Silakan coba lagi nanti.',
            ], 503);
        }

        return response()->json([
            'status' => true,
            'code' => 'otp_request_accepted',
            'message' => 'Jika email terdaftar, kode OTP reset password akan dikirim.',
        ], 202);
    }

    public function captchaChallenge(CaptchaService $captcha)
    {
        $challenge = $captcha->create();

        return response()->json([
            'status' => true,
            'captcha_id' => $challenge['id'],
            'question' => $challenge['question'],
            'expires_in' => $challenge['expires_in'],
        ]);
    }

    public function resetPasswordWithOtp(
        Request $request,
        PasswordResetOtpService $otpService,
        CaptchaService $captcha,
    )
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
            'password' => ['required', 'string', 'confirmed', new StrongPassword],
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        if (! $otpService->reset(
            strtolower($validated['email']),
            $validated['otp'],
            $validated['password'],
        )) {
            if ($retryAfter = $otpService->retryAfter($validated['email'])) {
                return $this->otpLockedResponse($retryAfter);
            }

            return response()->json([
                'status' => false,
                'code' => 'invalid_or_expired_otp',
                'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        return response()->json([
            'status' => true,
            'code' => 'password_reset',
            'message' => 'Password berhasil diubah.',
        ]);
    }

    /**
     * REGISTER
     */
    public function register(Request $request, ApiOtpService $otpService, CaptchaService $captcha)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users',
            'password' => ['required', 'string', new StrongPassword],
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        if ($otpService->isLockedOut($validated['email'])) {
            return $this->otpLockedResponse($otpService->retryAfter($validated['email']));
        }

        try {
            $otpService->start(
                $validated['name'],
                $validated['email'],
                $validated['password'],
            );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'otp_delivery_failed',
                'message' => 'Akun dibuat, tetapi email OTP gagal dikirim. Silakan minta OTP baru.',
                'requires_verification' => true,
                'token' => null,
            ], 503);
        }

        return response()->json([
            'status' => true,
            'code' => 'otp_sent',
            'message' => 'Registrasi berhasil. Masukkan kode OTP yang dikirim ke email Anda.',
            'requires_verification' => true,
            'token' => null,
            'email' => strtolower($validated['email']),
        ], 202);
    }

    public function verifyOtp(Request $request, ApiOtpService $otpService, CaptchaService $captcha)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        $user = $otpService->verify($validated['email'], $validated['otp']);

        if (! $user) {
            if ($retryAfter = $otpService->retryAfter($validated['email'])) {
                return $this->otpLockedResponse($retryAfter);
            }

            return response()->json([
                'status' => false,
                'code' => 'invalid_or_expired_otp',
                'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
                'token' => null,
            ], 422);
        }

        $token = $user->createToken('android_token')->plainTextToken;

        return response()->json([
            'status' => true,
            'code' => 'email_verified',
            'message' => 'Email berhasil diverifikasi.',
            'requires_verification' => false,
            'token' => $token,
            'user' => $user,
            'wallet' => $user->wallet()->first(),
        ]);
    }

    public function resendOtp(Request $request, ApiOtpService $otpService, CaptchaService $captcha)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        if ($otpService->isLockedOut($validated['email'])) {
            return $this->otpLockedResponse($otpService->retryAfter($validated['email']));
        }

        try {
            $otpService->resend($validated['email']);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'otp_delivery_failed',
                'message' => 'Email OTP gagal dikirim. Silakan coba lagi nanti.',
            ], 503);
        }

        return response()->json([
            'status' => true,
            'code' => 'otp_request_accepted',
            'message' => 'Jika email terdaftar dan belum diverifikasi, OTP akan dikirim.',
        ], 202);
    }

    /**
     * LOGIN MANUAL (EMAIL & PASSWORD)
     */
    public function login(Request $request, CaptchaService $captcha)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        $user = User::where('email', strtolower($request->input('email')))->first();

        if (! $user) {
            $pending = PendingRegistration::where('email', strtolower($request->input('email')))->first();

            if ($pending && Hash::check($request->input('password'), $pending->password_hash)) {
                return response()->json([
                    'status' => false,
                    'code' => 'email_not_verified',
                    'message' => 'Email belum diverifikasi. Masukkan OTP atau minta OTP baru.',
                    'requires_verification' => true,
                    'token' => null,
                    'user' => null,
                    'wallet' => null,
                ], 403);
            }

            return response()->json([
                'status' => false,
                'message' => 'Email atau password salah',
                'token' => null,
                'user' => null,
                'wallet' => null,
            ], 401);
        }

        if (! Hash::check($request->input('password'), $user->password)) {
            return response()->json([
                'status' => false,
                'message' => 'Email atau password salah',
                'token' => null,
                'user' => null,
                'wallet' => null
            ], 401);
        }

        if (! $user->email_verified_at) {
            return response()->json([
                'status' => false,
                'code' => 'email_not_verified',
                'message' => 'Email belum diverifikasi. Masukkan OTP atau minta OTP baru.',
                'requires_verification' => true,
                'token' => null,
                'user' => null,
                'wallet' => null,
            ], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        $defaultWallet = $user->wallet()->first();

        return response()->json([
            'status' => true,
            'message' => 'Login berhasil',
            'token' => $token,
            'user' => $user,
            'wallet' => $defaultWallet
        ]);
    }

    /**
     * LOGIN WITH GOOGLE (DITAMBAHKAN)
     */
    public function googleLogin(
        Request $request,
        GoogleLoginConfirmationService $confirmationService,
        CaptchaService $captcha,
    )
    {
        $validated = $request->validate([
            'id_token' => 'required|string',
            'captcha_id' => 'required|string|max:64',
            'captcha_answer' => 'required|integer|min:0|max:18',
        ]);

        if ($failure = $this->verifyCaptcha($validated, $captcha)) {
            return $failure;
        }

        $client = new Google_Client(['client_id' => config('services.google.client_id')]);
        $payload = $client->verifyIdToken($request->id_token);

        if (! $payload || empty($payload['email']) || empty($payload['sub']) || ! ($payload['email_verified'] ?? false)) {
            return response()->json([
                'status' => false,
                'code' => 'invalid_google_token',
                'message' => 'Token Google tidak valid atau email belum diverifikasi.',
                'token' => null,
                'user' => null,
                'wallet' => null,
            ], 401);
        }

        $user = User::where('google_id', $payload['sub'])
            ->orWhere('email', strtolower($payload['email']))
            ->first();

        if (! $user) {
            $user = User::create([
                'google_id' => $payload['sub'],
                'name' => $payload['name'] ?? 'Google User',
                'email' => strtolower($payload['email']),
                'password' => Hash::make(Str::random(32)),
            ]);
        } else {
            $user->forceFill(['google_id' => $user->google_id ?: $payload['sub']])->save();
        }

        try {
            $confirmationId = $confirmationService->start($user, 'api');
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'google_confirmation_delivery_failed',
                'message' => 'Email konfirmasi login gagal dikirim. Silakan coba lagi.',
            ], 503);
        }

        return response()->json([
            'status' => true,
            'code' => 'google_confirmation_required',
            'message' => 'Konfirmasi login melalui email sebelum melanjutkan.',
            'requires_confirmation' => true,
            'confirmation_id' => $confirmationId,
        ], 202);
    }

    public function completeGoogleLogin(
        string $requestId,
        GoogleLoginConfirmationService $confirmationService,
    ) {
        try {
            $status = $confirmationService->status($requestId);

            if (! $status || $status['channel'] !== 'api') {
                return response()->json([
                    'status' => false,
                    'code' => 'google_confirmation_expired',
                    'message' => 'Permintaan konfirmasi tidak ditemukan atau sudah kedaluwarsa.',
                ], 410);
            }

            if (! $status['confirmed']) {
                return response()->json([
                    'status' => true,
                    'code' => 'google_confirmation_pending',
                    'message' => 'Menunggu konfirmasi melalui email.',
                    'requires_confirmation' => true,
                ], 202);
            }

            $user = $confirmationService->consumeApiConfirmation($requestId);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'google_confirmation_unavailable',
                'message' => 'Konfirmasi login sedang tidak tersedia. Silakan coba lagi.',
            ], 503);
        }

        if (! $user) {
            return response()->json([
                'status' => false,
                'code' => 'google_confirmation_expired',
                'message' => 'Permintaan konfirmasi tidak ditemukan atau sudah digunakan.',
            ], 410);
        }

        return response()->json([
            'status' => true,
            'code' => 'google_login_confirmed',
            'message' => 'Login Google berhasil.',
            'requires_confirmation' => false,
            'token' => $user->createToken('google_token')->plainTextToken,
            'user' => $user,
            'wallet' => $user->wallet()->first(),
        ]);
    }

    /**
     * LOGOUT
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => true,
            'message' => 'Logout berhasil'
        ]);
    }

    /**
     * GET USER (Profile)
     */
    public function me(Request $request)
    {
        return response()->json([
            'status' => true,
            'message' => 'Profile berhasil dimuat',
            'user' => $request->user()
        ]);
    }

    private function verifyCaptcha(array $validated, CaptchaService $captcha): ?JsonResponse
    {
        if ($captcha->verify($validated['captcha_id'], (string) $validated['captcha_answer'])) {
            return null;
        }

        return response()->json([
            'status' => false,
            'code' => 'captcha_invalid',
            'message' => 'Jawaban CAPTCHA salah atau sudah kedaluwarsa. Minta soal baru.',
        ], 422);
    }

    private function otpLockedResponse(int $retryAfter): JsonResponse
    {
        return response()->json([
            'status' => false,
            'code' => 'otp_too_many_attempts',
            'message' => "Terlalu banyak percobaan OTP. Coba kembali dalam {$retryAfter} detik.",
            'retry_after' => $retryAfter,
        ], 429);
    }
}
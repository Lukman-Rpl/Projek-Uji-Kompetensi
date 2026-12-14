<?php

namespace App\Services;

use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetOtpService
{
    public function send(string $email): void
    {
        $email = Str::lower($email);
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        $storageKey = $this->storageKey($email);
        $attemptKey = $this->attemptKey($email);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $storageKey],
            ['token' => Hash::make($code), 'created_at' => now()],
        );
        RateLimiter::clear($attemptKey);

        try {
            Mail::to($user->email)->send(new PasswordResetOtpMail($code));
        } catch (Throwable $exception) {
            DB::table('password_reset_tokens')->where('email', $storageKey)->delete();

            throw $exception;
        }
    }

    public function isLockedOut(string $email): bool
    {
        return RateLimiter::tooManyAttempts($this->attemptKey(Str::lower($email)), 5);
    }

    public function retryAfter(string $email): int
    {
        return $this->isLockedOut($email)
            ? RateLimiter::availableIn($this->attemptKey(Str::lower($email)))
            : 0;
    }

    public function reset(string $email, string $code, string $password): bool
    {
        $email = Str::lower($email);
        $attemptKey = $this->attemptKey($email);

        if (RateLimiter::tooManyAttempts($attemptKey, 5)) {
            return false;
        }

        $wasReset = DB::transaction(function () use ($email, $code, $password, $attemptKey): bool {
            $user = User::whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if (! $user) {
                return false;
            }

            $storageKey = $this->storageKey($email);
            $resetToken = DB::table('password_reset_tokens')
                ->where('email', $storageKey)
                ->lockForUpdate()
                ->first();

            if (! $resetToken || ! $resetToken->created_at || now()->diffInMinutes($resetToken->created_at) > 10) {
                return false;
            }

            if (! Hash::check($code, $resetToken->token)) {
                RateLimiter::hit($attemptKey, 600);

                return false;
            }

            $user->update(['password' => $password]);
            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            DB::table('password_reset_tokens')->where('email', $storageKey)->delete();
            $user->tokens()->delete();

            return true;
        });

        if ($wasReset) {
            RateLimiter::clear($attemptKey);
        }

        return $wasReset;
    }

    private function storageKey(string $email): string
    {
        return 'otp:'.hash('sha256', $email);
    }

    private function attemptKey(string $email): string
    {
        return 'password-reset-otp:'.hash('sha256', $email);
    }
}

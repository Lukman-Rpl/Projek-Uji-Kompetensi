<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\EmailOtp;
use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class ApiOtpService
{
    private const LOCKOUT_SECONDS = 300;

    public function start(string $name, string $email, string $password): void
    {
        $email = strtolower($email);
        $code = $this->newCode();

        $pending = PendingRegistration::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password_hash' => Hash::make($password),
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(10),
                'attempts' => 0,
            ]);
        
        Mail::to($pending->email)->send(new RegistrationOtpMail($code));
    }

    public function hasPending(string $email): bool
    {
        return PendingRegistration::where('email', strtolower($email))
            ->where('expires_at', '>', now())
            ->exists();
    }

    public function verify(string $email, string $code): ?User
    {
        $email = strtolower($email);

        if ($this->isLockedOut($email)) {
            return null;
        }

        $user = DB::transaction(function () use ($email, $code): ?User {
            $pending = PendingRegistration::where('email', $email)
                ->lockForUpdate()
                ->first();

            if (! $pending) {
                return null;
            }

            if ($pending->expires_at->isPast()) {
                return null;
            }
            if ($pending->attempts >= 5) {
                $pending->update(['attempts' => 0]);
            }

            if (! Hash::check($code, $pending->code_hash)) {
                $attempts = (int) $pending->attempts + 1;
                $pending->update(['attempts' => $attempts]);
                if ($attempts >= 5) {
                    $this->lockOut($email);
                }

                return null;
            }

            if (User::where('email', $email)->exists()) {
                $pending->delete();

                return null;
            }

            $user = User::create([
                'name' => $pending->name,
                'email' => $pending->email,
                'password' => $pending->password_hash,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $pending->delete();

            return $user;
        });

        if ($user) {
            return $user;
        }

        return $this->verifyLegacyUserOtp($email, $code);
    }

    public function resend(string $email): bool
    {
        $email = strtolower($email);
        if ($this->isLockedOut($email)) {
            return false;
        }

        $pending = PendingRegistration::where('email', $email)->first();

        if ($pending) {
            $code = $this->newCode();
            $pending->forceFill([
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(10),
                'attempts' => 0,
            ])->save();

            Mail::to($pending->email)->send(new RegistrationOtpMail($code));

            return true;
        }

        $user = User::where('email', $email)->whereNull('email_verified_at')->first();

        if (! $user) {
            return false;
        }

        $code = $this->newCode();
        EmailOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
        EmailOtp::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);
        Mail::to($user->email)->send(new RegistrationOtpMail($code));

        return true;
    }

    private function verifyLegacyUserOtp(string $email, string $code): ?User
    {
        return DB::transaction(function () use ($email, $code): ?User {
            $user = User::where('email', $email)->lockForUpdate()->first();

            if (! $user || $user->email_verified_at) {
                return null;
            }

            $otp = EmailOtp::where('user_id', $user->id)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $otp || $otp->expires_at->isPast()) {
                return null;
            }
            if ($otp->attempts >= 5) {
                $otp->update(['attempts' => 0]);
            }

            if (! Hash::check($code, $otp->code_hash)) {
                $attempts = (int) $otp->attempts + 1;
                $otp->update(['attempts' => $attempts]);
                if ($attempts >= 5) {
                    $this->lockOut($email);
                }

                return null;
            }

            $otp->update(['used_at' => now()]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        });
    }

    private function newCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    public function isLockedOut(string $email): bool
    {
        return $this->retryAfter($email) > 0;
    }

    public function retryAfter(string $email): int
    {
        $expiresAt = Cache::get($this->lockoutKey($email));

        return is_int($expiresAt) || is_numeric($expiresAt)
            ? max(0, (int) $expiresAt - now()->timestamp)
            : 0;
    }

    private function lockOut(string $email): void
    {
        $expiresAt = now()->addSeconds(self::LOCKOUT_SECONDS);
        Cache::put($this->lockoutKey($email), $expiresAt->timestamp, $expiresAt);
    }

    private function lockoutKey(string $email): string
    {
        return 'registration-otp-lockout:'.hash('sha256', strtolower($email));
    }
}
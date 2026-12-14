<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Mail;

class LoginOtpService
{
    public function send(User $user, bool $remember = false): void
    {
        $code = (string) random_int(100000, 999999);

        session([
            'login_otp' => [
                'user_id' => $user->id,
                'email' => $user->email,
                'code_hash' => $this->hashCode($code),
                'expires_at' => now()->addMinutes(10)->timestamp,
                'attempts' => 0,
            ],
            'login_otp_remember' => $remember,
        ]);

        Mail::raw("Kode OTP login SakuBijak Anda: {$code}\nKode ini berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.", function ($message) use ($user) {
            $message->to($user->email)->subject('Kode OTP Login SakuBijak');
        });
    }

    public function verify(string $code): ?User
    {
        $challenge = session('login_otp');

        if (! $challenge || $challenge['expires_at'] < now()->timestamp || $challenge['attempts'] >= 5) {
            session()->forget(['login_otp', 'login_otp_remember']);

            return null;
        }

        $challenge['attempts']++;
        session(['login_otp' => $challenge]);

        if (! hash_equals($challenge['code_hash'], $this->hashCode($code))) {
            if ($challenge['attempts'] >= 5) {
                session()->forget(['login_otp', 'login_otp_remember']);
            }

            return null;
        }

        $user = User::find($challenge['user_id']);
        session()->forget('login_otp');

        return $user;
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
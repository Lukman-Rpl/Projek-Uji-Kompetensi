<?php

namespace App\Services;

use App\Mail\GoogleLoginConfirmationMail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class GoogleLoginConfirmationService
{
    private const EXPIRES_IN_MINUTES = 15;

    public function start(User $user, string $channel): string
    {
        $requestId = Str::random(48);
        $token = Str::random(64);
        $expiresAt = now()->addMinutes(self::EXPIRES_IN_MINUTES);

        Cache::put($this->cacheKey($requestId), [
            'user_id' => $user->id,
            'channel' => $channel,
            'token_hash' => Hash::make($token),
            'confirmed' => false,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);

        $confirmationUrl = route('google.confirm.show', [
            'requestId' => $requestId,
            'token' => $token,
        ]);

        try {
            Mail::to($user->email)->send(new GoogleLoginConfirmationMail(
                $confirmationUrl,
                self::EXPIRES_IN_MINUTES,
            ));
        } catch (Throwable $exception) {
            Cache::forget($this->cacheKey($requestId));

            throw $exception;
        }

        return $requestId;
    }

    /**
     * @return array{user: User, channel: string, confirmed: bool}|null
     */
    public function inspect(string $requestId, string $token): ?array
    {
        $data = Cache::get($this->cacheKey($requestId));

        if (! $this->validToken($data, $token)) {
            return null;
        }

        $user = User::find($data['user_id']);

        if (! $user) {
            return null;
        }

        return [
            'user' => $user,
            'channel' => $data['channel'],
            'confirmed' => $data['confirmed'],
        ];
    }

    /**
     * @return array{user: User, channel: string, confirmed: bool}|null
     */
    public function confirm(string $requestId, string $token): ?array
    {
        return Cache::lock($this->lockKey($requestId), 10)->block(2, function () use ($requestId, $token): ?array {
            $key = $this->cacheKey($requestId);
            $data = Cache::get($key);

            if (! $this->validToken($data, $token)) {
                return null;
            }

            $user = User::find($data['user_id']);

            if (! $user) {
                return null;
            }

            if ($data['confirmed']) {
                return null;
            }

            $user->forceFill(['email_verified_at' => $user->email_verified_at ?: now()])->save();
            $data['confirmed'] = true;

            if ($data['channel'] === 'api') {
                Cache::put($key, $data, Carbon::createFromTimestamp($data['expires_at']));
            } else {
                Cache::forget($key);
            }

            return [
                'user' => $user,
                'channel' => $data['channel'],
                'confirmed' => true,
            ];
        });
    }

    /**
     * @return array{channel: string, confirmed: bool}|null
     */
    public function status(string $requestId): ?array
    {
        $data = Cache::get($this->cacheKey($requestId));

        if (! is_array($data) || $data['expires_at'] <= now()->timestamp) {
            return null;
        }

        return [
            'channel' => $data['channel'],
            'confirmed' => $data['confirmed'],
        ];
    }

    public function consumeApiConfirmation(string $requestId): ?User
    {
        return Cache::lock($this->lockKey($requestId), 10)->block(2, function () use ($requestId): ?User {
            $key = $this->cacheKey($requestId);
            $data = Cache::get($key);

            if (! is_array($data)
                || $data['expires_at'] <= now()->timestamp
                || $data['channel'] !== 'api'
                || ! $data['confirmed']) {
                return null;
            }

            Cache::forget($key);

            return User::find($data['user_id']);
        });
    }

    private function validToken(mixed $data, string $token): bool
    {
        return is_array($data)
            && $data['expires_at'] > now()->timestamp
            && is_string($data['token_hash'])
            && Hash::check($token, $data['token_hash']);
    }

    private function cacheKey(string $requestId): string
    {
        return 'google-login-confirmation:'.hash('sha256', $requestId);
    }

    private function lockKey(string $requestId): string
    {
        return 'google-login-confirmation-lock:'.hash('sha256', $requestId);
    }
}

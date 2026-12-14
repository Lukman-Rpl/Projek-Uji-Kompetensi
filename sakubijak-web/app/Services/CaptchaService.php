<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CaptchaService
{
    /**
     * @return array{id: string, question: string, expires_in: int}
     */
    public function create(): array
    {
        $left = random_int(1, 9);
        $right = random_int(1, 9);
        $operation = random_int(0, 1) === 0 ? '+' : '-';

        if ($operation === '-' && $right > $left) {
            [$left, $right] = [$right, $left];
        }

        $answer = $operation === '+' ? $left + $right : $left - $right;
        $id = Str::random(48);

        Cache::put($this->cacheKey($id), Hash::make((string) $answer), now()->addMinutes(5));

        return [
            'id' => $id,
            'question' => "Berapakah {$left} {$operation} {$right}?",
            'expires_in' => 300,
        ];
    }

    public function verify(string $id, string $answer): bool
    {
        $answerHash = Cache::pull($this->cacheKey($id));

        return is_string($answerHash) && Hash::check(trim($answer), $answerHash);
    }

    private function cacheKey(string $id): string
    {
        return 'login-captcha:'.hash('sha256', $id);
    }
}

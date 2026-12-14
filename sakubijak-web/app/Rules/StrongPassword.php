<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (Str::length($value) < 8) {
            $fail('Password harus terdiri dari minimal 8 karakter.');
        }

        if (! preg_match('/\p{Lu}/u', $value)) {
            $fail('Password harus mengandung huruf besar.');
        }

        if (! preg_match('/\p{Ll}/u', $value)) {
            $fail('Password harus mengandung huruf kecil.');
        }

        if (! preg_match('/\p{N}/u', $value)) {
            $fail('Password harus mengandung angka.');
        }

        if (! preg_match('/[\p{P}\p{S}]/u', $value)) {
            $fail('Password harus mengandung simbol khusus.');
        }

        if (preg_match('/[\p{Z}\s]/u', $value)) {
            $fail('Password tidak boleh mengandung spasi.');
        }
    }
}

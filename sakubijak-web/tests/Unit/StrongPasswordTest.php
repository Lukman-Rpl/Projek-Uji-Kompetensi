<?php

namespace Tests\Unit;

use App\Rules\StrongPassword;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StrongPasswordTest extends TestCase
{
    #[DataProvider('invalidPasswords')]
    public function test_password_must_meet_every_strength_requirement(string $password): void
    {
        $validator = Validator::make(
            ['password' => $password],
            ['password' => [new StrongPassword]],
        );

        $this->assertTrue($validator->fails());
    }

    public function test_password_with_all_required_character_types_and_no_spaces_is_valid(): void
    {
        $validator = Validator::make(
            ['password' => 'StrongPass1!'],
            ['password' => [new StrongPassword]],
        );

        $this->assertTrue($validator->passes());
    }

    public static function invalidPasswords(): array
    {
        return [
            'missing uppercase' => ['strongpass1!'],
            'missing lowercase' => ['STRONGPASS1!'],
            'missing number' => ['StrongPass!'],
            'missing symbol' => ['StrongPass1'],
            'contains whitespace' => ['Strong Pass1!'],
            'contains unicode whitespace' => ["Strong\u{00A0}Pass1!"],
            'too short' => ['Short1!'],
        ];
    }
}

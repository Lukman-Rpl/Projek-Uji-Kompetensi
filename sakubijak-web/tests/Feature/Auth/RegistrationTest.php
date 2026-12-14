<?php

namespace Tests\Feature\Auth;

use App\Models\PendingRegistration;
use App\Services\CaptchaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200)
            ->assertSee('Verifikasi:', false)
            ->assertSee('name="captcha_id"', false);
    }

    public function test_new_users_can_register(): void
    {
        Mail::fake();

        $response = $this->post('/register', array_merge([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ], $this->captchaFields()));

        $response->assertRedirect(route('login.otp'));

        $this->assertGuest();
        $this->assertSame('test@example.com', session('registration_pending_email'));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('pending_registrations', ['email' => 'test@example.com']);
    }

    public function test_registration_rejects_missing_or_incorrect_captcha(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $this->from('/register')->post('/register', $payload)
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['captcha_id', 'captcha_answer']);

        $captcha = $this->captchaFields();
        $captcha['captcha_answer'] = (string) (((int) $captcha['captcha_answer'] + 1) % 19);

        $this->from('/register')->post('/register', array_merge($payload, $captcha))
            ->assertRedirect('/register')
            ->assertSessionHasErrors('captcha_answer');

        $this->assertDatabaseCount('pending_registrations', 0);
    }

    public function test_web_user_is_created_only_after_valid_otp(): void
    {
        Mail::fake();
        PendingRegistration::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password_hash' => Hash::make('password'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $response = $this->withSession([
            'registration_pending_email' => 'test@example.com',
        ])->post('/verify-otp', ['otp' => '123456']);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);
        $this->assertDatabaseMissing('pending_registrations', [
            'email' => 'test@example.com',
        ]);
    }

    /**
     * @return array{captcha_id: string, captcha_answer: string}
     */
    private function captchaFields(): array
    {
        $challenge = app(CaptchaService::class)->create();
        preg_match('/Berapakah (\d+) ([+-]) (\d+)\?/', $challenge['question'], $matches);

        $answer = $matches[2] === '+'
            ? (int) $matches[1] + (int) $matches[3]
            : (int) $matches[1] - (int) $matches[3];

        return [
            'captcha_id' => $challenge['id'],
            'captcha_answer' => (string) $answer,
        ];
    }
}

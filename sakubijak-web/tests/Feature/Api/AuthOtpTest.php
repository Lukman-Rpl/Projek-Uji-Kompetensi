<?php

namespace Tests\Feature\Api;

use App\Mail\RegistrationOtpMail;
use App\Mail\PasswordResetOtpMail;
use App\Mail\GoogleLoginConfirmationMail;
use App\Models\EmailOtp;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Services\CaptchaService;
use App\Services\GoogleLoginConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_captcha_endpoint_returns_a_challenge_without_the_answer(): void
    {
        $this->getJson('/api/auth/captcha')
            ->assertOk()
            ->assertJsonStructure(['captcha_id', 'question', 'expires_in'])
            ->assertJsonMissingPath('answer');
    }

    public function test_api_login_rejects_an_invalid_captcha_answer(): void
    {
        $user = User::factory()->create();
        $captcha = $this->captchaFields();
        $captcha['captcha_answer'] = (string) (((int) $captcha['captcha_answer'] + 1) % 19);

        $this->postJson('/api/auth/login', array_merge([
            'email' => $user->email,
            'password' => 'password',
        ], $captcha))->assertUnprocessable()
            ->assertJsonPath('code', 'captcha_invalid');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_login_requires_captcha_challenge_and_answer(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);
    }

    public function test_api_captcha_challenge_can_only_be_used_once(): void
    {
        $user = User::factory()->create();
        $captcha = $this->captchaFields();
        $payload = array_merge([
            'email' => $user->email,
            'password' => 'password',
        ], $captcha);

        $this->postJson('/api/auth/login', $payload)->assertOk();
        $this->postJson('/api/auth/login', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'captcha_invalid');
    }

    public function test_password_reset_request_sends_an_otp_to_the_registered_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/auth/password/forgot', array_merge(
            ['email' => $user->email],
            $this->captchaFields(),
        ))
            ->assertAccepted()
            ->assertJsonPath('code', 'otp_request_accepted')
            ->assertJsonMissingPath('otp');

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
        ]);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);
        Mail::assertSent(PasswordResetOtpMail::class, fn (PasswordResetOtpMail $mail) => $mail->hasTo($user->email));
    }

    public function test_password_can_be_reset_with_a_valid_password_reset_otp(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('android_token');
        DB::table('password_reset_tokens')->insert([
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
            'token' => Hash::make('123456'),
            'created_at' => now(),
        ]);

        $this->postJson('/api/auth/password/reset', array_merge([
            'email' => $user->email,
            'otp' => '123456',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ], $this->captchaFields()))->assertOk()
            ->assertJsonPath('code', 'password_reset');

        $this->assertTrue(Hash::check('StrongPass1!', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
    }

    public function test_password_reset_sends_otp_for_unverified_user_without_replacing_registration_otp(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $registrationOtp = EmailOtp::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/password/forgot', array_merge(
            ['email' => $user->email],
            $this->captchaFields(),
        ))
            ->assertAccepted();

        $this->assertNull($registrationOtp->fresh()->used_at);
        $this->assertDatabaseCount('email_otps', 1);
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
        ]);
        Mail::assertSent(PasswordResetOtpMail::class, fn (PasswordResetOtpMail $mail) => $mail->hasTo($user->email));
    }

    public function test_google_api_login_returns_a_token_only_after_email_confirmation(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $requestId = app(GoogleLoginConfirmationService::class)->start($user, 'api');
        $confirmationPath = null;

        $this->getJson('/api/auth/google/confirmation/'.$requestId)
            ->assertStatus(202)
            ->assertJsonPath('code', 'google_confirmation_pending')
            ->assertJsonMissingPath('token');

        Mail::assertSent(GoogleLoginConfirmationMail::class, function (GoogleLoginConfirmationMail $mail) use ($user, &$confirmationPath): bool {
            $path = parse_url($mail->confirmationUrl, PHP_URL_PATH);
            $confirmationPath = $path;

            $this->get($path)->assertOk()->assertSee('Ya, ini saya');
            $this->assertNull($user->fresh()->email_verified_at);
            $this->post($path)->assertOk()->assertSee('Kembali ke aplikasi SakuBijak');

            return true;
        });

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->post($confirmationPath)
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->getJson('/api/auth/google/confirmation/'.$requestId)
            ->assertOk()
            ->assertJsonPath('code', 'google_login_confirmed')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->getJson('/api/auth/google/confirmation/'.$requestId)
            ->assertGone()
            ->assertJsonPath('code', 'google_confirmation_expired');
    }

    public function test_registration_sends_otp_without_returning_an_auth_token(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/auth/register', array_merge([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password' => 'StrongPass1!',
        ], $this->captchaFields()));

        $response->assertAccepted()
            ->assertJsonPath('status', true)
            ->assertJsonPath('code', 'otp_sent')
            ->assertJsonPath('requires_verification', true)
            ->assertJsonPath('token', null)
            ->assertJsonMissingPath('user')
            ->assertJsonMissingPath('wallet');

        $this->assertDatabaseCount('users', 0);
        $pending = PendingRegistration::where('email', 'otp@example.com')->firstOrFail();
        $this->assertNotSame('StrongPass1!', $pending->password_hash);
        $this->assertNotSame('123456', $pending->code_hash);
        Mail::assertSent(RegistrationOtpMail::class, fn (RegistrationOtpMail $mail) => $mail->hasTo($pending->email));
    }

    public function test_registration_requires_a_strong_password(): void
    {
        $this->postJson('/api/auth/register', array_merge([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password' => 'weakpass',
        ], $this->captchaFields()))->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_valid_otp_verifies_email_and_returns_a_sanctum_token(): void
    {
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $response = $this->postJson('/api/auth/verify-otp', array_merge([
            'email' => 'otp@example.com',
            'otp' => '123456',
        ], $this->captchaFields()));

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('code', 'email_verified')
            ->assertJsonPath('requires_verification', false)
            ->assertJsonStructure(['token', 'user', 'wallet']);
        $user = User::where('email', 'otp@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseMissing('pending_registrations', ['email' => 'otp@example.com']);
    }

    public function test_invalid_otp_is_rejected_and_attempt_is_recorded(): void
    {
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/verify-otp', array_merge([
            'email' => 'otp@example.com',
            'otp' => '654321',
        ], $this->captchaFields()))->assertUnprocessable()->assertJsonPath('code', 'invalid_or_expired_otp');

        $this->assertSame(1, PendingRegistration::first()->attempts);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_five_invalid_registration_otp_attempts_lock_verification_and_resend(): void
    {
        Mail::fake();
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'locked@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->postJson('/api/auth/verify-otp', array_merge([
                'email' => 'locked@example.com',
                'otp' => '654321',
            ], $this->captchaFields()));

            if ($attempt < 5) {
                $response->assertUnprocessable()
                    ->assertJsonPath('code', 'invalid_or_expired_otp');
            } else {
                $response->assertStatus(429)
                    ->assertJsonPath('code', 'otp_too_many_attempts')
                    ->assertJsonStructure(['retry_after']);
                $this->assertGreaterThan(0, $response->json('retry_after'));
                $this->assertLessThanOrEqual(300, $response->json('retry_after'));
            }
        }

        $this->assertSame(5, PendingRegistration::first()->attempts);
        $this->postJson('/api/auth/verify-otp', array_merge([
            'email' => 'locked@example.com',
            'otp' => '123456',
        ], $this->captchaFields()))->assertStatus(429)
            ->assertJsonPath('code', 'otp_too_many_attempts');

        $this->travel(61)->seconds();
        $this->postJson('/api/auth/resend-otp', array_merge([
            'email' => 'locked@example.com',
        ], $this->captchaFields()))->assertStatus(429)
            ->assertJsonPath('code', 'otp_too_many_attempts');

        $this->travel(301)->seconds();
        $this->postJson('/api/auth/verify-otp', array_merge([
            'email' => 'locked@example.com',
            'otp' => '123456',
        ], $this->captchaFields()))->assertOk()
            ->assertJsonPath('code', 'email_verified');

        Mail::assertNothingSent();
    }

    public function test_expired_otp_is_rejected(): void
    {
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/auth/verify-otp', array_merge([
            'email' => 'otp@example.com',
            'otp' => '123456',
        ], $this->captchaFields()))->assertUnprocessable();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_is_rejected_for_unverified_account(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/login', array_merge([
            'email' => $user->email,
            'password' => 'password',
        ], $this->captchaFields()))->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified')
            ->assertJsonPath('token', null);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_reports_pending_registration_as_unverified_without_creating_a_user(): void
    {
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'pending@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/login', array_merge([
            'email' => 'pending@example.com',
            'password' => 'password123',
        ], $this->captchaFields()))->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified')
            ->assertJsonPath('token', null);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_resend_otp_creates_a_new_code_for_unverified_user(): void
    {
        Mail::fake();
        PendingRegistration::create([
            'name' => 'OTP User',
            'email' => 'otp@example.com',
            'password_hash' => Hash::make('password123'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/resend-otp', array_merge(
            ['email' => 'otp@example.com'],
            $this->captchaFields(),
        ))
            ->assertAccepted()
            ->assertJsonPath('code', 'otp_request_accepted');

        $this->assertDatabaseCount('pending_registrations', 1);
        Mail::assertSent(RegistrationOtpMail::class);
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

    public function test_registration_and_password_reset_reject_requests_without_captcha(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'OTP User',
            'email' => 'no-captcha@example.com',
            'password' => 'StrongPass1!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);

        $this->postJson('/api/auth/password/forgot', [
            'email' => 'no-captcha@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);
    }

    public function test_otp_verification_and_resend_require_captcha(): void
    {
        $this->postJson('/api/auth/verify-otp', [
            'email' => 'no-captcha@example.com',
            'otp' => '123456',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);

        $this->postJson('/api/auth/resend-otp', [
            'email' => 'no-captcha@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);
    }

    public function test_google_login_requires_captcha(): void
    {
        $this->postJson('/api/auth/google', [
            'id_token' => 'not-verified-without-captcha',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha_id', 'captcha_answer']);
    }
}
<?php

namespace Tests\Feature\Auth;

use App\Mail\GoogleLoginConfirmationMail;
use App\Models\User;
use App\Services\CaptchaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertSee('action="/login"', false)
            ->assertSee('Verifikasi:', false)
            ->assertSee('name="captcha_id"', false);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', array_merge([
            'email' => $user->email,
            'password' => 'wrong-password',
        ], $this->captchaFields()));

        $this->assertGuest();
    }

    public function test_users_can_authenticate_without_an_otp_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', array_merge([
            'email' => $user->email,
            'password' => 'password',
        ], $this->captchaFields()));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login_otp'));
    }

    public function test_web_login_is_rejected_when_captcha_answer_is_wrong(): void
    {
        $user = User::factory()->create();
        $captcha = $this->captchaFields();
        $captcha['captcha_answer'] = (string) (((int) $captcha['captcha_answer'] + 1) % 19);

        $this->from('/login')->post('/login', array_merge([
            'email' => $user->email,
            'password' => 'password',
        ], $captcha))->assertRedirect('/login')
            ->assertSessionHasErrors('captcha_answer');

        $this->assertGuest();
    }

    public function test_web_login_requires_a_captcha_challenge_and_answer(): void
    {
        $user = User::factory()->create();

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors(['captcha_id', 'captcha_answer']);

        $this->assertGuest();
    }

    public function test_google_login_requires_email_confirmation_before_creating_a_web_session(): void
    {
        Mail::fake();
        $googleUser = GoogleUser::fake([
            'id' => 'google-user-123',
            'name' => 'Google User',
            'email' => 'google@example.com',
        ]);
        $provider = \Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();

        $user = User::where('email', 'google@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        Mail::assertSent(GoogleLoginConfirmationMail::class, function (GoogleLoginConfirmationMail $mail): bool {
            $path = parse_url($mail->confirmationUrl, PHP_URL_PATH);

            $this->get($path)->assertOk()->assertSee('Ya, ini saya');
            $this->assertGuest();
            $this->post($path)->assertRedirect(route('dashboard', absolute: false));

            return true;
        });

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_users_can_authenticate_with_a_valid_otp(): void
    {
        $user = User::factory()->create();

        $response = $this->withSession([
            'login_otp' => [
                'user_id' => $user->id,
                'email' => $user->email,
                'code_hash' => hash_hmac('sha256', '123456', (string) config('app.key')),
                'expires_at' => now()->addMinutes(10)->timestamp,
                'attempts' => 0,
            ],
            'login_otp_remember' => false,
        ])->post('/verify-otp', ['otp' => '123456']);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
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

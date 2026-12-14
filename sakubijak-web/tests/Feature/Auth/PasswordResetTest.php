<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Mail\PasswordResetOtpMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_otp_can_be_requested(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
        ]);
        Mail::assertSent(PasswordResetOtpMail::class, fn (PasswordResetOtpMail $mail) => $mail->hasTo($user->email));
    }

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('Kirim kode OTP')
            ->assertSee('Reset kata sandi');
    }

    public function test_password_can_be_reset_with_valid_otp(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        DB::table('password_reset_tokens')->insert([
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
            'token' => Hash::make('123456'),
            'created_at' => now(),
        ]);

        $this->post('/reset-password/otp', [
                'email' => $user->email,
                'otp' => '123456',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ])
            ->assertRedirect(route('login', absolute: false))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('StrongPass1!', $user->fresh()->password));
    }

    public function test_invalid_password_reset_otp_is_rejected(): void
    {
        $user = User::factory()->create();
        DB::table('password_reset_tokens')->insert([
            'email' => 'otp:'.hash('sha256', strtolower($user->email)),
            'token' => Hash::make('123456'),
            'created_at' => now(),
        ]);

        $this->from('/forgot-password')->post('/reset-password/otp', [
                'email' => $user->email,
                'otp' => '654321',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors('otp');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}

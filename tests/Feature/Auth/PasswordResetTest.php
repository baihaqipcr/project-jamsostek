<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
        $response->assertSessionHas('status', 'Tautan pemulihan kata sandi telah dikirim ke email Anda.');
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.')
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_reset_link_validation_errors_are_in_indonesian(): void
    {
        $response = $this->post('/forgot-password', []);

        $response->assertSessionHasErrors([
            'email' => 'Email wajib diisi.',
        ]);
    }

    public function test_unknown_reset_email_error_is_in_indonesian(): void
    {
        $response = $this->from('/forgot-password')->post('/forgot-password', [
            'email' => 'tidak-terdaftar@example.test',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Akun dengan alamat email tersebut tidak ditemukan.',
        ]);
    }

    public function test_invalid_reset_token_error_is_in_indonesian(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/reset-password/invalid')->post('/reset-password', [
            'token' => 'invalid',
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Tautan pemulihan tidak valid atau telah kedaluwarsa.',
        ]);
    }
}

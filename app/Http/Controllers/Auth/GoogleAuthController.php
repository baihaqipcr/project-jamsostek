<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()->route('login')->withErrors([
                'email' => 'Login Google belum dikonfigurasi. Lengkapi kredensial Google di .env.',
            ]);
        }

        $redirectUri = (string) config('services.google.redirect');
        $parsedRedirect = parse_url($redirectUri);
        $redirectHost = $parsedRedirect['host'] ?? null;
        $redirectPort = $parsedRedirect['port'] ?? null;
        $redirectScheme = $parsedRedirect['scheme'] ?? $request->getScheme();

        if ($redirectHost && ($redirectHost !== $request->getHost() || ($redirectPort !== null && $redirectPort !== $request->getPort()))) {
            $canonicalAuthority = $redirectScheme.'://'.$redirectHost.($redirectPort ? ':'.$redirectPort : '');

            return redirect()->away($canonicalAuthority.$request->getRequestUri());
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            Log::warning('Google OAuth callback gagal karena state sesi tidak cocok.', [
                'host' => $request->getHost(),
                'port' => $request->getPort(),
                'redirect_uri' => config('services.google.redirect'),
            ]);

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi login Google kedaluwarsa atau host tidak sesuai. Silakan coba masuk lagi.',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Google OAuth callback gagal.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('login')->withErrors([
                'email' => 'Autentikasi Google tidak berhasil. Silakan coba lagi.',
            ]);
        }

        $googleId = $googleUser->getId();
        $googleEmail = $googleUser->getEmail()
            ? mb_strtolower((string) $googleUser->getEmail())
            : null;

        if (blank($googleId) || blank($googleEmail)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Google tidak memberikan identitas email yang valid.',
            ]);
        }

        $user = User::query()
            ->where('google_id', $googleId)
            ->orWhere('email', $googleEmail)
            ->first();

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Google belum terdaftar sebagai petugas. Gunakan akun yang terdaftar.',
            ]);
        }

        $updates = [];

        if ($user->google_id !== $googleId) {
            $updates['google_id'] = $googleId;
        }

        if ($user->email_verified_at === null) {
            $updates['email_verified_at'] = now();
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('potensi.index'));
    }
}

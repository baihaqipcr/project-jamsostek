<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable) {
            return redirect()->route('login')->withErrors([
                'email' => 'Autentikasi Google tidak berhasil. Silakan coba lagi.',
            ]);
        }

        $user = User::query()
            ->where('google_id', $googleUser->getId())
            ->orWhere('email', $googleUser->getEmail())
            ->first();

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Google belum terdaftar sebagai petugas. Gunakan akun yang terdaftar.',
            ]);
        }

        $user->update(['google_id' => $googleUser->getId()]);
        Auth::login($user, true);

        return redirect()->intended(route('potensi.index'));
    }
}

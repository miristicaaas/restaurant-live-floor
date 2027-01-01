<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Dipanggil saat aplikasi web dibuka; sekaligus memberi cookie XSRF-TOKEN. */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user?->is_active ? $this->present($user) : null,
            'app' => [
                'name' => config('app.name'),
                'timezone' => config('restaurant.timezone'),
                'demo' => config('restaurant.demo'),
                // Kunci ini memang dibuat untuk browser; rahasianya (REVERB_APP_SECRET) tidak pernah dikirim.
                'realtime_key' => config('broadcasting.default') === 'reverb' ? config('broadcasting.connections.reverb.key') : null,
            ],
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $key = 'login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            abort(429, "Terlalu banyak percobaan masuk. Coba lagi dalam {$minutes} menit.");
        }
        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($key, 300);
            // Pesan sengaja sama untuk email tak terdaftar, sandi salah, dan akun nonaktif.
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return response()->json(['user' => $this->present($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['user' => null]);
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role->value];
    }
}

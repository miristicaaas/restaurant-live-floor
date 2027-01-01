<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Akun yang dinonaktifkan langsung kehilangan akses, tanpa menunggu sesinya habis. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            abort(401, 'Akun Anda sudah dinonaktifkan.');
        }

        return $next($request);
    }
}

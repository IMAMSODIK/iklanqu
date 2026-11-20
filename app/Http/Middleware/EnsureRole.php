<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi akses berdasarkan role user.
 * Pakai: ->middleware('role:admin') atau ->middleware('role:admin,verifikator')
 * Non-API (web): redirect ke dashboard dengan pesan error.
 * API: balas JSON 403.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Butuh role: ' . implode(',', $roles) . '.',
                ], 403);
            }

            return redirect('/dashboard')->with('error', 'Akses ditolak. Halaman khusus ' . implode('/', $roles) . '.');
        }

        return $next($request);
    }
}

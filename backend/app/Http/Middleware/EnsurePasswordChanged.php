<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun dengan password dari admin (must_change_password) hanya boleh memakai
 * endpoint yang dibutuhkan untuk login & mengganti password, sampai password diganti.
 */
class EnsurePasswordChanged
{
    private const ALLOWED = [
        'api/me', 'api/me/menus', 'api/me/permissions', 'api/me/password',
        'api/auth/logout', 'api/time', 'api/push-tokens', 'api/push-tokens/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->is(...self::ALLOWED)) {
            return response()->json([
                'success' => false,
                'message' => 'Ganti password terlebih dahulu.',
                'errors' => ['code' => 'password_change_required'],
            ], 403);
        }

        return $next($request);
    }
}

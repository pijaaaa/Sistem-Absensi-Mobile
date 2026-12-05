<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Bila sudah masuk, halaman login menawarkan "keluar & ganti akun" alih-alih diam-diam ke dashboard. */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Halaman tujuan tersimpan bisa berasal dari akun sebelumnya (mis. sesi superadmin
        // berakhir di Manajemen Akses); hanya dipakai bila akun yang login boleh membukanya.
        $intended = $request->session()->pull('url.intended');

        return redirect()->to($intended && $this->canOpen($request->user(), $intended) ? $intended : route('dashboard'));
    }

    private function canOpen(User $user, string $url): bool
    {
        try {
            $route = app('router')->getRoutes()->match(Request::create($url));
        } catch (\Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')
                && ! $user->can(substr($middleware, strlen('permission:')))) {
                return false;
            }
        }

        return true;
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

<?php

namespace App\Providers;

use App\Models\Employee;
use App\Observers\EmployeeObserver;
use App\Services\Face\FaceServiceClient;
use App\Services\FcmService;
use App\Support\Access\PermissionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionService::class);

        $this->app->singleton(FaceServiceClient::class, fn () => new FaceServiceClient(
            config('services.face.url'),
            (string) config('services.face.secret'),
        ));

        $this->app->singleton(FcmService::class, fn () => new FcmService(
            config('services.fcm.project_id'),
            config('services.fcm.service_account_json'),
        ));
    }

    public function boot(): void
    {
        Employee::observe(EmployeeObserver::class);

        // Login: dibatasi per akun+IP (bukan per IP saja), agar karyawan yang berbagi IP
        // (Wi-Fi kantor, proxy) tidak saling memblokir; batas IP longgar menahan brute force.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(6)->by('login:'.Str::lower((string) $request->input('login')).'|'.$request->ip()),
            Limit::perMinute(60)->by('login-ip:'.$request->ip()),
        ]);

        // Gerbang izin: setiap ability berformat "modul.aksi" dicek dari tabel izin.
        Gate::before(function ($user, string $ability) {
            if ($user->isSuperadmin()) {
                return true;
            }

            if (! str_contains($ability, '.')) {
                return null;
            }

            $service = app(PermissionService::class);

            if (! in_array($ability, $service->allKeys(), true)) {
                return null;
            }

            return $service->userHas($user, $ability);
        });
    }
}

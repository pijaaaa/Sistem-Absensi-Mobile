<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->validated('login');

        $user = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? User::where('email', $login)->first()
            : Employee::where('nip', $login)->first()?->user;

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['NIP/email atau password salah.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['Akun tidak aktif. Hubungi admin.'],
            ]);
        }

        $token = $user->createToken($request->validated('device_name') ?? 'mobile')->plainTextToken;

        $device = null;

        if ($user->employee && $request->filled('device_uid')) {
            $bound = app(DeviceService::class)->bindOnLogin(
                $user->employee,
                $request->validated('device_uid'),
                $request->validated('device_name'),
            );
            $device = $bound ? ['id' => $bound->id, 'type' => $bound->type] : null;
        }

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'device' => $device,
                'user' => new UserResource($this->loadUser($user)),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * Ganti password sendiri. Sesi di perangkat lain ikut dicabut; sesi saat ini tetap.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $user = $request->user();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        // Cabut sesi lain; sesi yang sedang dipakai tetap (bila memang token API).
        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $current->id))
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah.',
            'data' => null,
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'avatar.image' => 'File harus berupa gambar.',
            'avatar.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        $user = $request->user();
        $old = $user->avatar_path;
        // Disk privat: foto hanya bisa diambil lewat API yang terautentikasi.
        $user->update(['avatar_path' => $request->file('avatar')->store('avatars', 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto profil diperbarui.',
            'data' => new UserResource($this->loadUser($user)),
        ]);
    }

    public function avatar(User $user): StreamedResponse
    {
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return Storage::disk('local')->response($user->avatar_path, null, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => new UserResource($this->loadUser($request->user())),
        ]);
    }

    private function loadUser(User $user): User
    {
        return $user->load('employee.department', 'employee.workLocation');
    }
}

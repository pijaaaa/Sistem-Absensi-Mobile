<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()->load('employee.department', 'employee.workLocation')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->input('section') === 'password') {
            // Password lama wajib: sesi yang tertinggal terbuka tidak bisa dipakai mengambil alih akun.
            $data = $request->validateWithBag('password', [
                'current_password' => ['required', 'current_password:web'],
                'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
            ], [
                'current_password.current_password' => 'Password saat ini salah.',
                'password.different' => 'Password baru harus berbeda dari password saat ini.',
            ]);

            $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
            // Login aplikasi HP dengan password lama ikut dicabut.
            $user->tokens()->delete();
            AuditLogger::record('updated', $user, null, ['password' => 'diganti']);

            return back()->with('status', 'Password diganti. Login di aplikasi HP perlu diulang dengan password baru');
        }

        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $user->update(['name' => $data['name']]);

        return back()->with('status', 'Profil diperbarui');
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Permission;
use App\Models\RolePermission;
use App\Support\Access\PermissionService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccessController extends Controller
{
    public function __construct(private PermissionService $permissions) {}

    public function index(): View
    {
        $modules = Module::with('permissions')->orderBy('sort_order')->get();

        $roles = collect(Role::cases())->mapWithKeys(function (Role $role) {
            return [$role->value => [
                'label' => $role->label(),
                'granted' => $this->permissions->granted($role->value),
            ]];
        });

        return view('access.index', compact('modules', 'roles'));
    }

    public function update(Request $request): RedirectResponse
    {
        $submitted = $request->input('matrix', []);
        $permissionIds = Permission::pluck('id', 'key');
        $old = [];
        $new = [];

        foreach (Role::cases() as $role) {
            $roleValue = $role->value;
            $old[$roleValue] = $this->permissions->granted($roleValue)->all();

            // Superadmin selalu punya semua izin (implisit); kolomnya hanya informasi.
            if ($role === Role::SUPERADMIN) {
                $new[$roleValue] = $old[$roleValue];

                continue;
            }

            // Sinkron sekaligus per role (bukan grant/revoke per izin yang masing-masing membersihkan cache).
            $desired = collect(array_keys($submitted[$roleValue] ?? []))
                ->map(fn ($key) => $permissionIds[$key] ?? null)
                ->filter()
                ->values();

            RolePermission::where('role', $roleValue)->whereNotIn('permission_id', $desired)->delete();
            $existing = RolePermission::where('role', $roleValue)->pluck('permission_id');
            foreach ($desired->diff($existing) as $id) {
                RolePermission::create(['role' => $roleValue, 'permission_id' => $id]);
            }

            $new[$roleValue] = $permissionIds->filter(fn ($id) => $desired->contains($id))->keys()->all();
        }

        $this->permissions->flushAll();
        AuditLogger::record('access.updated', null, $old, $new);

        return redirect()->route('access.index')->with('status', 'Hak akses disimpan');
    }
}

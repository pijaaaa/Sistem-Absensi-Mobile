<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\EmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'role' => ['nullable', 'in:karyawan,manager_department,hr'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
            'face' => ['nullable', 'in:terdaftar,belum'],
        ]);

        $employees = Employee::with(['department', 'workLocation', 'user'])
            ->withCount('faceTemplates')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('nip', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $like)));
            })
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->whereHas('user', fn ($u) => $u->where('role', $role)))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('is_active', $status === 'aktif'))
            ->when($filters['face'] ?? null, fn ($q, $face) => $face === 'terdaftar' ? $q->has('faceTemplates') : $q->doesntHave('faceTemplates'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            // Ringkasan seluruh karyawan (tidak ikut filter) untuk chip filter cepat.
            'stats' => [
                'aktif' => Employee::where('is_active', true)->count(),
                'nonaktif' => Employee::where('is_active', false)->count(),
                'belum_wajah' => Employee::where('is_active', true)->doesntHave('faceTemplates')->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('employees.form', $this->formData(['employee' => new Employee]));
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $employee = DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
                'must_change_password' => true, // password awal dari admin
                'role' => $request->validated('role'),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return Employee::create([
                'user_id' => $user->id,
                'nip' => $request->validated('nip'),
                'name' => $request->validated('name'),
                'department_id' => $request->validated('department_id'),
                'work_location_id' => $request->validated('work_location_id'),
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

        AuditLogger::record('created', $employee, null, $employee->getAttributes());

        return redirect()->route('employees.index')->with('status', 'Karyawan dibuat.');
    }

    public function edit(Employee $employee): View
    {
        return view('employees.form', $this->formData(compact('employee')));
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $old = $employee->getAttributes();

        DB::transaction(function () use ($request, $employee) {
            $userData = [
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'role' => $request->validated('role'),
                'is_active' => $request->boolean('is_active', true),
            ];

            $passwordReset = $request->filled('password');
            if ($passwordReset) {
                $userData['password'] = $request->validated('password');
                $userData['must_change_password'] = true;
            }

            $employee->user->update($userData);

            // Reset oleh admin: semua sesi lama keluar; karyawan login ulang lalu wajib ganti password.
            if ($passwordReset) {
                $employee->user->tokens()->delete();
            }

            $employee->update([
                'nip' => $request->validated('nip'),
                'name' => $request->validated('name'),
                'department_id' => $request->validated('department_id'),
                'work_location_id' => $request->validated('work_location_id'),
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

        AuditLogger::record('updated', $employee, $old, $employee->getChanges());

        return redirect()->route('employees.index')->with('status', 'Karyawan diperbarui.');
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $old = $employee->getAttributes();
        DB::transaction(function () use ($employee) {
            $user = $employee->user;
            $employee->delete();
            $user?->delete();
        });
        AuditLogger::record('deleted', $employee, $old, null);

        return redirect()->route('employees.index')->with('status', 'Karyawan dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(array $extra = []): array
    {
        return array_merge([
            'departments' => Department::orderBy('name')->get(),
            'locations' => WorkLocation::orderBy('name')->get(),
        ], $extra);
    }
}

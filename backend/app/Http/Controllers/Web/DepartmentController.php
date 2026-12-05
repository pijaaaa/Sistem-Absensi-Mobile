<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\DepartmentRequest;
use App\Models\Department;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        $departments = Department::withCount(['employees as all_employees_count', 'employees' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get();

        return view('departments.index', compact('departments'));
    }

    public function create(): View
    {
        return view('departments.form', ['department' => new Department]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $department = Department::create($request->validated());
        AuditLogger::record('created', $department, null, $department->getAttributes());

        return redirect()->route('departments.index')->with('status', 'Departemen ditambahkan');
    }

    public function edit(Department $department): View
    {
        return view('departments.form', compact('department'));
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $old = $department->getOriginal();
        $department->update($request->validated());
        AuditLogger::record('updated', $department, $old, $department->getChanges());

        return redirect()->route('departments.index')->with('status', 'Departemen diperbarui');
    }

    public function destroy(Department $department): RedirectResponse
    {
        // Karyawan memakai cascadeOnDelete: menghapus departemen yang masih dipakai akan
        // ikut menghapus karyawan & seluruh riwayat absensinya.
        if ($department->employees()->exists()) {
            return back()->with('error', 'Tidak bisa dihapus: masih ada karyawan di departemen ini. Pindahkan karyawannya dulu.');
        }

        $old = $department->getAttributes();
        $department->delete();
        AuditLogger::record('deleted', $department, $old, null);

        return redirect()->route('departments.index')->with('status', 'Departemen dihapus');
    }
}

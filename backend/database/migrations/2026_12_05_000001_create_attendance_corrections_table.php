<?php

use App\Models\Module;
use App\Models\Permission;
use App\Support\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->enum('type', ['check_in', 'check_out']);
            $table->time('time');
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'date']);
            $table->index('status');
        });

        // Modul & izin baru; hanya menambah, tidak menimpa hak akses yang sudah diatur admin.
        $module = Module::updateOrCreate(
            ['key' => 'attendance_corrections'],
            ['label' => 'Koreksi Absen', 'platform' => 'both', 'extra_actions' => ['approve'], 'sort_order' => 99],
        );
        foreach (['view', 'create', 'update', 'delete', 'approve'] as $action) {
            Permission::updateOrCreate(
                ['key' => "attendance_corrections.$action"],
                ['module_id' => $module->id, 'action' => $action],
            );
        }

        $grants = [
            'karyawan' => ['view', 'create'],
            'manager_department' => ['view', 'create', 'approve'],
            'hr' => ['view', 'approve'],
        ];
        $service = app(PermissionService::class);
        foreach ($grants as $role => $actions) {
            foreach ($actions as $action) {
                $service->grant($role, "attendance_corrections.$action");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Permission::where('key', 'like', 'attendance_corrections.%')->delete();
        Module::where('key', 'attendance_corrections')->delete();
    }
};

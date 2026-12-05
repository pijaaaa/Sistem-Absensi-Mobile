<?php

use App\Http\Controllers\Api\AttendanceApprovalController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceCorrectionController;
use App\Http\Controllers\Api\AttendanceSyncController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\FaceController;
use App\Http\Controllers\Api\LeaveRequestController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SummaryController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'password.changed'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me/password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');
    Route::post('/me/avatar', [AuthController::class, 'uploadAvatar'])->middleware('throttle:10,1');
    Route::get('/users/{user}/avatar', [AuthController::class, 'avatar']);

    Route::get('/me/menus', [MeController::class, 'menus']);
    Route::get('/me/permissions', [MeController::class, 'permissions']);

    Route::get('/departments', [DepartmentController::class, 'index'])
        ->middleware('permission:departments.view');

    Route::prefix('face')->group(function () {
         // Daftar/hapus wajah jarang dilakukan; dibatasi agar tidak bisa diganti-ganti cepat.
         Route::post('/enroll', [FaceController::class, 'enroll'])->middleware('throttle:5,10');
         Route::get('/template', [FaceController::class, 'show']);
         Route::delete('/template', [FaceController::class, 'destroy'])->middleware('throttle:5,10');
         Route::post('/verify', [FaceController::class, 'verify'])->middleware('throttle:30,1');
    });

    Route::get('/devices', [DeviceController::class, 'index']);
    Route::get('/devices/status', [DeviceController::class, 'status']);
    Route::post('/devices/register-backup', [DeviceController::class, 'registerBackup']);

    Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])
        ->middleware(['permission:attendance.create', 'throttle:30,1']);
    Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])
        ->middleware(['permission:attendance.create', 'throttle:30,1']);

    Route::get('/time', [AttendanceSyncController::class, 'serverTime']);
    Route::post('/attendance/sync', [AttendanceSyncController::class, 'sync'])
        ->middleware(['permission:attendance.create', 'throttle:30,1']);

    Route::get('/attendance-approval', [AttendanceApprovalController::class, 'index'])
        ->middleware('permission:attendance_approval.view');
    Route::post('/attendance-approval/{attendance}/approve', [AttendanceApprovalController::class, 'approve'])
        ->middleware('permission:attendance_approval.approve');
    Route::post('/attendance-approval/{attendance}/reject', [AttendanceApprovalController::class, 'reject'])
        ->middleware('permission:attendance_approval.approve');

    Route::post('/leave-requests', [LeaveRequestController::class, 'store'])
        ->middleware('permission:leave_requests.create');
    Route::get('/leave-requests', [LeaveRequestController::class, 'index'])
        ->middleware('permission:leave_requests.view');
    Route::get('/leave-requests/{leave}/attachment', [LeaveRequestController::class, 'attachment'])
        ->middleware('permission:leave_requests.view');
    Route::delete('/leave-requests/{leave}', [LeaveRequestController::class, 'destroy'])
        ->middleware('permission:leave_requests.create');
    Route::get('/leave-balance', [LeaveRequestController::class, 'balance'])
        ->middleware('permission:leave_requests.view');
    Route::get('/leave-approval', [LeaveRequestController::class, 'inbox'])
        ->middleware('permission:leave_requests.approve');
    Route::post('/leave-approval/{leave}/approve', [LeaveRequestController::class, 'approve'])
        ->middleware('permission:leave_requests.approve');
    Route::post('/leave-approval/{leave}/reject', [LeaveRequestController::class, 'reject'])
        ->middleware('permission:leave_requests.approve');

    Route::post('/attendance-corrections', [AttendanceCorrectionController::class, 'store'])
        ->middleware(['permission:attendance_corrections.create', 'throttle:20,1']);
    Route::get('/attendance-corrections', [AttendanceCorrectionController::class, 'index'])
        ->middleware('permission:attendance_corrections.view');
    Route::get('/attendance-correction-approval', [AttendanceCorrectionController::class, 'inbox'])
        ->middleware('permission:attendance_corrections.approve');
    Route::post('/attendance-correction-approval/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])
        ->middleware('permission:attendance_corrections.approve');
    Route::post('/attendance-correction-approval/{correction}/reject', [AttendanceCorrectionController::class, 'reject'])
        ->middleware('permission:attendance_corrections.approve');

    Route::get('/attendance/summary', [SummaryController::class, 'self'])
        ->middleware('permission:attendance.view');
    Route::get('/attendance/logs', [SummaryController::class, 'logs'])
        ->middleware('permission:attendance.view');
    Route::get('/team-stats', [SummaryController::class, 'team'])
        ->middleware('permission:team_stats.view');
    Route::get('/team-attendance/detail', [SummaryController::class, 'teamAttendanceDetail'])
        ->middleware('permission:team_stats.view');

    Route::post('/push-tokens', [NotificationController::class, 'registerToken']);
    Route::delete('/push-tokens/{token}', [NotificationController::class, 'deleteToken']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::get('/me/notification-preferences', [NotificationController::class, 'preferences']);
    Route::put('/me/notification-preferences', [NotificationController::class, 'updatePreferences']);
});

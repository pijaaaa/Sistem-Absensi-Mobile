<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan koreksi absen (lupa absen masuk/pulang) yang menunggu persetujuan atasan. */
class AttendanceCorrection extends Model
{
    protected $fillable = [
        'employee_id', 'date', 'type', 'time', 'reason',
        'status', 'approver_id', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}

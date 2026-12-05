<?php

namespace App\Models;

use App\Services\ScheduleService;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['date', 'name'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        // Daftar libur di-cache selamanya oleh ScheduleService; segarkan setiap ada perubahan
        // agar job alfa & pengingat langsung memakai tanggal merah terbaru.
        static::saved(fn () => app(ScheduleService::class)->flushCache());
        static::deleted(fn () => app(ScheduleService::class)->flushCache());
    }
}

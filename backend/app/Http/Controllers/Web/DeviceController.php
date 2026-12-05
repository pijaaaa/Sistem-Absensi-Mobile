<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Device;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:primary,backup'],
        ]);

        $devices = Device::with('employee.department')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like)));
            })
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        // Absen terakhir per perangkat (jam dinding WIB, lihat Attendance::wallClockIso).
        $lastUsed = Attendance::whereIn('device_id', $devices->pluck('id'))
            ->selectRaw('device_id, MAX(check_in_at) as last_at')
            ->groupBy('device_id')
            ->pluck('last_at', 'device_id');

        $counts = Device::selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

        return view('devices.index', compact('devices', 'filters', 'lastUsed', 'counts'));
    }

    public function destroy(Device $device): RedirectResponse
    {
        $old = $device->getAttributes();
        $device->delete();
        AuditLogger::record('device.reset', null, $old, null);

        return back()->with('status', 'Perangkat direset. Karyawan bisa mendaftarkan perangkat baru saat login berikutnya');
    }
}

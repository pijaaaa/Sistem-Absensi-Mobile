<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $logs = AuditLog::with('actor')
            ->when($request->filled('actor_id'), fn ($q) => $q->where('actor_id', $request->input('actor_id')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            // Tanggal filter = tanggal WIB; created_at disimpan UTC.
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=',
                \Carbon\Carbon::parse($request->input('from'), config('app.schedule_timezone'))->startOfDay()->utc()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=',
                \Carbon\Carbon::parse($request->input('to'), config('app.schedule_timezone'))->endOfDay()->utc()))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $actors = User::orderBy('name')->get(['id', 'name']);
        // Pilihan jenis aksi dengan label yang bisa dibaca (mis. "menyetujui pengajuan").
        $actions = AuditLog::query()->distinct()->orderBy('action')->pluck('action')
            ->mapWithKeys(fn ($action) => [$action => ucfirst((new AuditLog(['action' => $action]))->summary())]);

        return view('audit-logs.index', compact('logs', 'actors', 'actions'));
    }
}

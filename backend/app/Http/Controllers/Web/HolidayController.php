<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $today = now(config('app.schedule_timezone'))->startOfDay();
        $year = (int) $request->input('year', $today->year);
        $search = trim((string) $request->input('search', ''));
        $holidays = Holiday::whereYear('date', $year)
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('date')
            ->get();
        $next = Holiday::whereDate('date', '>=', $today->toDateString())->orderBy('date')->first();

        return view('holidays.index', compact('holidays', 'year', 'search', 'today', 'next'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'unique:holidays,date'],
            'name' => ['required', 'string', 'max:100'],
        ], [
            'date.unique' => 'Tanggal merah ini sudah ada.',
        ]);

        $holiday = Holiday::create($data);
        AuditLogger::record('created', $holiday, null, $holiday->getAttributes());

        return back()->with('status', 'Tanggal merah ditambahkan.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $old = $holiday->getAttributes();
        $holiday->delete();
        AuditLogger::record('deleted', $holiday, $old, null);

        return back()->with('status', 'Tanggal merah dihapus.');
    }
}

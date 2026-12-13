<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $access = $this->access();

        // Everything below covers only the areas this user is assigned to.
        $bookings = fn () => $access->scope(Booking::query(), $user, 'bookings.view');
        $byStatus = $bookings()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $stats = [
            'total_bookings' => (int) $byStatus->sum(),
            'pending_bookings' => (int) ($byStatus['pending'] ?? 0),
            'confirmed_bookings' => (int) ($byStatus['confirmed'] ?? 0),
            // Money is shown only with the finance permission.
            'total_revenue' => $user->can('finance.view')
                ? $access->scope(Booking::query(), $user, 'finance.view')->where('payment_status', 'paid')->sum('total_amount')
                : null,
            'total_areas' => $access->scope(ConservationArea::query(), $user, 'areas.view', 'id')->count(),
            'total_users' => $user->can('users.view') ? User::where('role', 'user')->count() : null,
        ];

        $recentBookings = $bookings()->with(['conservationArea'])
            ->latest()
            ->take(8)
            ->get();

        $bookingsByArea = $access->scope(ConservationArea::query(), $user, 'bookings.view', 'id')
            ->withCount('bookings')
            ->orderBy('bookings_count', 'desc')
            ->get();

        $lastBackup = $user->can('settings.view') ? Backup::where('status', 'completed')->latest()->first() : null;

        return view('admin.dashboard', compact('stats', 'recentBookings', 'bookingsByArea', 'lastBackup'));
    }
}

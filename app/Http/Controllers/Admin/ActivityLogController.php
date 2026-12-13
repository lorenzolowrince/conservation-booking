<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = ActivityLog::with(['user', 'subject', 'area'])->latest('created_at');

        // Entries for the user's areas only. Entries with no area (sign-ins,
        // user and rate changes) need access to every area.
        $areaIds = $this->access()->areaIds($user, 'audit.view');
        if ($areaIds !== null) {
            $query->where(function ($q) use ($areaIds, $user) {
                $q->whereIn('conservation_area_id', $areaIds ?: [0]);
                if ($this->access()->hasAllAreas($user, 'audit.view')) {
                    $q->orWhereNull('conservation_area_id');
                }
            });
        }

        if ($request->filled('area')) {
            $query->where('conservation_area_id', $request->integer('area'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->to);
        }

        $logs = $query->paginate(30)->withQueryString();
        $users = User::whereIn('role', User::ADMIN_PANEL_ROLES)->orderBy('name')->get();
        $areas = $this->access()->areas($user, 'audit.view');

        return view('admin.activity-log.index', compact('logs', 'users', 'areas'));
    }
}

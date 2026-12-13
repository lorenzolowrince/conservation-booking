<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ConservationArea;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Catalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Roles & Access Control (the default permissions of each role) and
 * Conservation Area Access Assignment (which areas each person works in).
 */
class AccessController extends Controller
{
    /** Roles whose permissions can be changed: admin-panel roles except Super Admin. */
    private function editableRoles()
    {
        return Role::with('permissions:id,key')->where('admin_panel', true)
            ->where('key', '!=', User::ROLE_SUPER_ADMIN)->orderBy('id')->get();
    }

    public function updateRoles(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super Administrator can change role permissions.');

        $request->validate(['perm' => 'nullable|array', 'perm.*' => 'array', 'perm.*.*' => 'string']);
        $input = $request->input('perm', []);
        $permissionIds = Permission::pluck('id', 'key');
        $changed = 0;

        DB::transaction(function () use ($input, $permissionIds, &$changed) {
            foreach ($this->editableRoles() as $role) {
                $before = $role->permissions->pluck('key')->sort()->values()->all();
                $after = collect($input[$role->key] ?? [])
                    ->filter(fn ($key) => $permissionIds->has($key))->unique()->sort()->values()->all();
                if ($before === $after) {
                    continue;
                }
                $role->permissions()->sync($permissionIds->only($after)->values()->all());
                $changed++;
                ActivityLog::record(ActivityLog::ACTION_ROLE_PERMISSIONS_CHANGED, $role,
                    "Permissions of the {$role->name} role changed.", changes: [
                        'added' => array_values(array_diff($after, $before)),
                        'removed' => array_values(array_diff($before, $after)),
                    ]);
            }
        });
        $this->access()->flush();

        return back()->with('success', $changed ? 'Role permissions saved. They apply from the next page each person opens.' : 'No changes.');
    }

    public function areas(Request $request)
    {
        $users = User::whereIn('role', Role::where('admin_panel', true)->pluck('key'))
            ->with('areas:id', 'roleModel:key,name')->orderByRaw("role = 'super_admin' desc")->orderBy('name')->get();

        return view('admin.access.areas', [
            'users' => $users,
            'areas' => ConservationArea::orderBy('sort_order')->orderBy('name')->get(['id', 'short_name', 'name']),
        ]);
    }

    public function updateAreas(Request $request)
    {
        $request->validate([
            'areas' => 'nullable|array', 'areas.*' => 'array', 'areas.*.*' => 'integer|exists:conservation_areas,id',
            'all' => 'nullable|array', 'all.*' => 'boolean',
        ]);
        $me = $request->user();
        $changed = 0;

        $users = User::whereIn('id', array_keys($request->input('rows', [])))->with('areas:id')->get();
        DB::transaction(function () use ($request, $me, $users, &$changed) {
            foreach ($users as $user) {
                // Never your own access, and Super Admins have every area anyway.
                if ($user->is($me) || $user->isSuperAdmin() || ! $this->access()->isPanelRole($user->role)) {
                    continue;
                }
                $beforeAreas = $user->areas->pluck('id')->sort()->values()->all();
                $afterAreas = collect($request->input("areas.{$user->id}", []))->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                $beforeAll = (bool) $user->all_areas;
                $afterAll = $request->boolean("all.{$user->id}");
                if ($beforeAreas === $afterAreas && $beforeAll === $afterAll) {
                    continue;
                }
                $user->forceFill(['all_areas' => $afterAll])->save();
                $user->areas()->sync(collect($afterAreas)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $me->id]])->all());
                $this->access()->flush($user);
                $changed++;
                ActivityLog::record(ActivityLog::ACTION_USER_AREAS_CHANGED, $user, "Areas of {$user->email} changed.", changes: [
                    'before' => ['all_areas' => $beforeAll, 'areas' => $beforeAreas],
                    'after' => ['all_areas' => $afterAll, 'areas' => $afterAreas],
                ]);
            }
        });

        return back()->with('success', $changed ? "Area access saved for {$changed} " . str('person')->plural($changed) . '.' : 'No changes.');
    }
}

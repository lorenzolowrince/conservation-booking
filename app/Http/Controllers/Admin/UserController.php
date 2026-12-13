<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ConservationArea;
use App\Models\Permission;
use App\Models\PermissionOverride;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Catalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * User management: role, assigned areas, per-user permission overrides and
 * active status. Every change is written to the audit log with the values
 * before and after. Nobody can change their own role, areas, permissions or
 * status, and only a Super Admin can create, edit or promote a Super Admin.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()->with('areas')->latest();

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('area')) {
            $areaId = $request->integer('area');
            $query->where(fn ($q) => $q->where('all_areas', true)
                ->orWhereHas('areas', fn ($a) => $a->whereKey($areaId)));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate(20)->withQueryString();
        $roles = $this->roles();
        $areas = ConservationArea::orderBy('sort_order')->orderBy('name')->get();

        return view('admin.users.index', compact('users', 'roles', 'areas'));
    }

    public function create(Request $request)
    {
        return view('admin.users.create', $this->formData($request, new User(['is_active' => true])));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
        ] + $this->accessRules());

        $this->guardSuperAdminRole($request, $validated['role']);

        $user = DB::transaction(function () use ($request, $validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'is_active' => $request->boolean('is_active', true),
                'all_areas' => $request->boolean('all_areas'),
                'email_verified_at' => now(),
            ]);

            $this->syncAreas($request, $user, $validated['areas'] ?? []);
            $this->syncOverrides($user, $validated['overrides'] ?? []);

            return $user;
        });

        ActivityLog::record(ActivityLog::ACTION_USER_CREATED, $user,
            "User {$user->email} created as {$user->roleLabel()}.",
            changes: ['after' => $this->snapshot($user)]);

        return redirect()->route('admin.users.index')->with('success', 'User created.');
    }

    public function edit(Request $request, User $user)
    {
        $this->guardSuperAdminTarget($request, $user);

        return view('admin.users.edit', $this->formData($request, $user));
    }

    public function update(Request $request, User $user)
    {
        $this->guardSuperAdminTarget($request, $user);

        $self = $user->is($request->user());
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
        ] + ($self ? [] : $this->accessRules()));

        $before = $this->snapshot($user);

        // Your own role, areas, permissions and status are never taken from
        // the form: that would let an account raise its own access.
        if (! $self) {
            $this->guardSuperAdminRole($request, $validated['role']);

            if ($user->isSuperAdmin()
                && ($validated['role'] !== User::ROLE_SUPER_ADMIN || ! $request->boolean('is_active', true))
                && User::where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->count() <= 1) {
                return back()->with('error', 'Cannot change this account: ' . $user->name . ' is the only remaining active Super Admin.')->withInput();
            }
        }

        DB::transaction(function () use ($request, $user, $validated, $self) {
            $user->name = $validated['name'];
            $user->email = $validated['email'];
            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            if (! $self) {
                $user->role = $validated['role'];
                $user->all_areas = $request->boolean('all_areas');
                $this->applyActive($user, $request->boolean('is_active', true));
            }

            $user->save();

            if (! $self) {
                $this->syncAreas($request, $user, $validated['areas'] ?? []);
                $this->syncOverrides($user, $validated['overrides'] ?? []);
            }
        });

        $this->access()->flush($user);
        $this->auditChanges($user, $before, $this->snapshot($user->fresh()), ! empty($validated['password']));

        return redirect()->route('admin.users.index')->with('success', 'User updated.');
    }

    /** Quick activate / deactivate from the list. */
    public function toggleActive(Request $request, User $user)
    {
        $this->guardSuperAdminTarget($request, $user);

        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $activate = ! $user->is_active;
        if (! $activate && $user->isSuperAdmin()
            && User::where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'Cannot deactivate ' . $user->name . ': they are the only remaining active Super Admin.');
        }

        $before = $this->snapshot($user);
        $this->applyActive($user, $activate);
        $user->save();
        $this->access()->flush($user);
        $this->auditChanges($user, $before, $this->snapshot($user->fresh()), false);

        return back()->with('success', $activate ? "{$user->name} can sign in again." : "{$user->name} has been deactivated and signed out.");
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardSuperAdminTarget($request, $user);

        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->isSuperAdmin() && User::where('role', User::ROLE_SUPER_ADMIN)->count() <= 1) {
            return back()->with('error', 'Cannot delete ' . $user->name . ': they are the only remaining Super Admin.');
        }

        if ($user->bookings()->exists()) {
            return back()->with('error', $user->name . ' has existing bookings and cannot be deleted. Deactivate the account instead.');
        }

        $snapshot = $this->snapshot($user);
        ActivityLog::record(ActivityLog::ACTION_USER_DELETED, $user,
            "User {$user->email} deleted.", changes: ['before' => $snapshot]);

        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User deleted.');
    }

    /** What each role can do, read from the live role permissions. */
    public function matrix()
    {
        $roles = Role::with('permissions:id,key')->orderBy('id')->get();
        $granted = $roles->mapWithKeys(fn (Role $r) => [
            $r->key => $r->key === User::ROLE_SUPER_ADMIN ? ['*'] : $r->permissions->pluck('key')->all(),
        ]);

        return view('admin.users.matrix', [
            'roles' => $roles,
            'granted' => $granted,
            'modules' => Catalogue::MODULES,
            'actions' => Catalogue::ACTIONS,
        ]);
    }

    // ---- helpers ------------------------------------------------------

    private function roles()
    {
        return Role::orderBy('id')->get();
    }

    private function accessRules(): array
    {
        return [
            'role' => ['required', Rule::in(Role::pluck('key')->all() ?: User::ROLES)],
            'is_active' => 'nullable|boolean',
            'all_areas' => 'nullable|boolean',
            'areas' => 'nullable|array',
            'areas.*' => 'integer|exists:conservation_areas,id',
            // overrides[<area id or *>][<module.action>] = allow | deny
            'overrides' => 'nullable|array',
            'overrides.*' => 'array',
            'overrides.*.*' => 'nullable|in:allow,deny,default',
        ];
    }

    /** Only a Super Admin can hand out the Super Admin role. */
    private function guardSuperAdminRole(Request $request, string $role): void
    {
        if ($role === User::ROLE_SUPER_ADMIN && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Administrator can grant the Super Administrator role.');
        }
    }

    /** Only a Super Admin can change a Super Admin account. */
    private function guardSuperAdminTarget(Request $request, User $user): void
    {
        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Administrator can change a Super Administrator account.');
        }
    }

    private function formData(Request $request, User $user): array
    {
        $overrides = $user->exists
            ? $user->permissionOverrides()->with('permission:id,key')->get()
                ->mapWithKeys(fn (PermissionOverride $o) => [
                    ($o->conservation_area_id ?? '*') . ':' . $o->permission->key => $o->allowed ? 'allow' : 'deny',
                ])->all()
            : [];

        return [
            'user' => $user,
            'roles' => $this->roles(),
            'areas' => ConservationArea::orderBy('sort_order')->orderBy('name')->get(),
            'assigned' => $user->exists ? $user->areas()->pluck('conservation_areas.id')->all() : [],
            'overrides' => $overrides,
            'modules' => Catalogue::MODULES,
            'roleDefaults' => Role::with('permissions:id,key')->get()
                ->mapWithKeys(fn (Role $r) => [$r->key => $r->key === User::ROLE_SUPER_ADMIN ? ['*'] : $r->permissions->pluck('key')->all()]),
            'self' => $user->exists && $user->is($request->user()),
        ];
    }

    private function syncAreas(Request $request, User $user, array $areaIds): void
    {
        $sync = collect($areaIds)->map(fn ($id) => (int) $id)->unique()
            ->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id]])->all();

        $user->areas()->sync($sync);
    }

    /** Replace the user's overrides with those in the form ("default" removes one). */
    private function syncOverrides(User $user, array $input): void
    {
        $permissionIds = Permission::pluck('id', 'key');
        $rows = [];

        foreach ($input as $scope => $values) {
            $areaId = $scope === '*' ? null : (int) $scope;
            if ($areaId !== null && ! ConservationArea::whereKey($areaId)->exists()) {
                throw ValidationException::withMessages(['overrides' => 'Unknown conservation area in permissions.']);
            }

            foreach ((array) $values as $key => $value) {
                if (! in_array($value, ['allow', 'deny'], true)) {
                    continue;
                }
                if (! isset($permissionIds[$key])) {
                    throw ValidationException::withMessages(['overrides' => "Unknown permission {$key}."]);
                }
                if ($areaId !== null && ! Catalogue::isScoped($key)) {
                    throw ValidationException::withMessages(['overrides' => "{$key} applies to every area and cannot be set per area."]);
                }

                $rows[] = [
                    'user_id' => $user->id,
                    'permission_id' => $permissionIds[$key],
                    'conservation_area_id' => $areaId,
                    'allowed' => $value === 'allow',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        PermissionOverride::where('user_id', $user->id)->delete();
        if ($rows) {
            PermissionOverride::insert($rows);
        }
    }

    /**
     * Deactivating signs the account out everywhere at once: its sessions
     * are deleted and its "remember me" token replaced.
     */
    private function applyActive(User $user, bool $active): void
    {
        if ($user->is_active === $active) {
            return;
        }

        $user->is_active = $active;
        $user->deactivated_at = $active ? null : now();

        if (! $active) {
            $user->setRememberToken(Str::random(60));
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    /** The access-relevant state of an account, for before/after audit records. */
    private function snapshot(User $user): array
    {
        $areaCodes = $user->exists
            ? $user->areas()->orderBy('code')->pluck('code')->all()
            : [];
        $overrides = $user->exists
            ? $user->permissionOverrides()->with(['permission:id,key', 'area:id,code'])->get()
                ->map(fn (PermissionOverride $o) => ($o->area?->code ?? 'all') . ':' . $o->permission->key . '=' . ($o->allowed ? 'allow' : 'deny'))
                ->sort()->values()->all()
            : [];

        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => (bool) $user->is_active,
            'all_areas' => (bool) $user->all_areas,
            'areas' => $areaCodes,
            'overrides' => $overrides,
        ];
    }

    private function auditChanges(User $user, array $before, array $after, bool $passwordChanged): void
    {
        $diff = fn (array $keys) => [
            'before' => array_intersect_key($before, array_flip($keys)),
            'after' => array_intersect_key($after, array_flip($keys)),
        ];

        if ($before['role'] !== $after['role']) {
            ActivityLog::record(ActivityLog::ACTION_USER_ROLE_CHANGED, $user,
                "Role of {$user->email} changed from {$before['role']} to {$after['role']}.", changes: $diff(['role']));
        }
        if ($before['areas'] !== $after['areas'] || $before['all_areas'] !== $after['all_areas']) {
            ActivityLog::record(ActivityLog::ACTION_USER_AREAS_CHANGED, $user,
                "Areas of {$user->email} changed.", changes: $diff(['all_areas', 'areas']));
        }
        if ($before['overrides'] !== $after['overrides']) {
            ActivityLog::record(ActivityLog::ACTION_USER_PERMISSIONS_CHANGED, $user,
                "Permissions of {$user->email} changed.", changes: $diff(['overrides']));
        }
        if ($before['is_active'] !== $after['is_active']) {
            ActivityLog::record($after['is_active'] ? ActivityLog::ACTION_USER_ACTIVATED : ActivityLog::ACTION_USER_DEACTIVATED, $user,
                "Account {$user->email} " . ($after['is_active'] ? 'activated.' : 'deactivated and signed out.'));
        }

        $profile = array_keys(array_diff_assoc(
            array_intersect_key($after, array_flip(['name', 'email'])),
            array_intersect_key($before, array_flip(['name', 'email'])),
        ));
        if ($profile || $passwordChanged) {
            ActivityLog::record(ActivityLog::ACTION_USER_UPDATED, $user,
                "User {$user->email} updated (" . implode(', ', array_merge($profile, $passwordChanged ? ['password'] : [])) . ').',
                changes: $diff($profile));
        }
    }
}

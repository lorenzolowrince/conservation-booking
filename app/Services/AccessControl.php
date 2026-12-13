<?php

namespace App\Services;

use App\Models\AvailabilityBlock;
use App\Models\ConservationArea;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Catalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides what a user may do. Used by the Gate (so
 * `can:bookings.edit,booking` route middleware and @can work), by
 * controllers to filter queries to the user's areas, and by views.
 *
 * A user may use permission P in area A when:
 *   - the account is active, and
 *   - the user is a Super Admin (everything, everywhere), or
 *   - the role is an admin-panel role, and
 *   - for area modules: A is one of the user's areas (or the user has
 *     "All areas"), and
 *   - the user's exception for P in A, else their exception for P in all
 *     areas, else the role's permission, allows P.
 *
 * Without an area, an area permission is allowed when the user has it in at
 * least one of their areas (used to show a page or menu item); the page then
 * lists only those areas, via scope() / areaIds().
 *
 * Everything is read from the database once per request (scoped singleton),
 * so a revoked permission or deactivated account applies from the next request.
 */
class AccessControl
{
    /** @var array<int, array{role: array<string,bool>, areas: ?array<int>, overrides: array<string, bool>}> */
    private array $cache = [];

    private ?array $panelRoles = null;

    public function allows(?User $user, string $permission, mixed $area = null): bool
    {
        if (! $user || $user->is_active === false || ! Catalogue::exists($permission)) {
            return false;
        }

        if ($user->role === User::ROLE_SUPER_ADMIN) {
            return true;
        }

        if (! $this->isPanelRole($user->role)) {
            return false;
        }

        if (! Catalogue::isScoped($permission)) {
            return $this->effective($user, $permission, null);
        }

        // No particular area: allowed if the user holds it in at least one
        // area (or holds it everywhere through "All areas", even before any
        // area exists). Listing pages then filter to those areas.
        if ($area === null) {
            return ($user->all_areas && $this->effective($user, $permission, null))
                || $this->areaIds($user, $permission) !== [];
        }

        $areaId = $this->areaIdOf($area);
        if ($areaId === null) {
            return false;
        }

        return in_array($areaId, $this->assignedAreaIds($user), true)
            && $this->effective($user, $permission, $areaId);
    }

    /**
     * The areas where the user has this permission. Returns null for "no
     * restriction" (Super Admin); an empty array means none.
     *
     * @return array<int>|null
     */
    public function areaIds(?User $user, string $permission): ?array
    {
        if (! $user || $user->is_active === false || ! Catalogue::exists($permission)) {
            return [];
        }
        if ($user->role === User::ROLE_SUPER_ADMIN) {
            return null;
        }
        if (! $this->isPanelRole($user->role)) {
            return [];
        }

        return array_values(array_filter(
            $this->assignedAreaIds($user),
            fn (int $id) => $this->effective($user, $permission, $id),
        ));
    }

    /** Limit a query to rows in the user's areas for this permission. */
    public function scope(Builder|\Illuminate\Database\Query\Builder $query, ?User $user, string $permission, string $column = 'conservation_area_id'): Builder|\Illuminate\Database\Query\Builder
    {
        $ids = $this->areaIds($user, $permission);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    /** The areas (models) the user may use this permission in, for dropdowns. */
    public function areas(?User $user, string $permission)
    {
        return $this->scope(ConservationArea::query()->orderBy('sort_order')->orderBy('name'), $user, $permission, 'id')->get();
    }

    /** True when the user is not limited to some areas for this permission (Super Admin, or All areas with it everywhere). */
    public function hasAllAreas(?User $user, string $permission): bool
    {
        $ids = $this->areaIds($user, $permission);

        return $ids === null
            || ($user->all_areas && count($ids) === ConservationArea::count());
    }

    public function isPanelRole(?string $role): bool
    {
        if ($role === null) {
            return false;
        }
        $this->panelRoles ??= rescue(
            fn () => Role::where('admin_panel', true)->pluck('key')->all(),
            fn () => User::ADMIN_PANEL_ROLES,
            false,
        );

        return in_array($role, $this->panelRoles ?: User::ADMIN_PANEL_ROLES, true);
    }

    /** Forget cached permissions (after changing a user's access in this request). */
    public function flush(?User $user = null): void
    {
        if ($user) {
            unset($this->cache[$user->id]);
        } else {
            $this->cache = [];
            $this->panelRoles = null;
        }
    }

    /** The conservation area a record belongs to. */
    public function areaIdOf(mixed $subject): ?int
    {
        return match (true) {
            $subject === null => null,
            is_int($subject) => $subject,
            is_string($subject) && ctype_digit($subject) => (int) $subject,
            $subject instanceof ConservationArea => $subject->id,
            $subject instanceof AvailabilityBlock => $subject->package?->conservation_area_id ?? $subject->accommodationType?->conservation_area_id,
            $subject instanceof Model && $subject->getAttribute('conservation_area_id') !== null => (int) $subject->getAttribute('conservation_area_id'),
            default => null,
        };
    }

    // ---- internals --------------------------------------------------------

    /** @return array<int> */
    private function assignedAreaIds(User $user): array
    {
        $data = $this->load($user);

        return $data['areas'] ?? ConservationArea::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function effective(User $user, string $permission, ?int $areaId): bool
    {
        $data = $this->load($user);

        if ($areaId !== null && array_key_exists("{$areaId}:{$permission}", $data['overrides'])) {
            return $data['overrides']["{$areaId}:{$permission}"];
        }
        if (array_key_exists("*:{$permission}", $data['overrides'])) {
            return $data['overrides']["*:{$permission}"];
        }

        return $data['role'][$permission] ?? false;
    }

    private function load(User $user): array
    {
        return $this->cache[$user->id] ??= [
            'role' => DB::table('permission_role')
                ->join('roles', 'roles.id', '=', 'permission_role.role_id')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('roles.key', $user->role)
                ->pluck('permissions.key')
                ->mapWithKeys(fn ($key) => [$key => true])
                ->all(),
            // null = "All areas": every area, including ones added later.
            'areas' => $user->all_areas
                ? null
                : DB::table('conservation_area_user')->where('user_id', $user->id)->pluck('conservation_area_id')->map(fn ($id) => (int) $id)->all(),
            'overrides' => DB::table('permission_user')
                ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
                ->where('permission_user.user_id', $user->id)
                ->get(['permissions.key', 'permission_user.conservation_area_id', 'permission_user.allowed'])
                ->mapWithKeys(fn ($o) => [($o->conservation_area_id ?? '*') . ':' . $o->key => (bool) $o->allowed])
                ->all(),
        ];
    }
}

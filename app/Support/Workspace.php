<?php

namespace App\Support;

use App\Models\ConservationArea;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Support\Collection;

/**
 * The area workspace (docs/area-workspace.md): which conservation area a
 * person is working in. People limited to some areas land on their area's
 * workspace; the last area opened is remembered for the session.
 */
class Workspace
{
    public const SESSION = 'workspace_area_id';

    /** Areas the person may open a workspace for. */
    public static function areas(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        // Looked up once per request (the header and the page both ask).
        $key = 'workspace.areas.' . $user->id;
        $attributes = request()->attributes;
        if (! $attributes->has($key)) {
            $attributes->set($key, app(AccessControl::class)->areas($user, 'areas.view'));
        }

        return $attributes->get($key);
    }

    /** True when the person works in some areas only (not a Super Administrator or All areas). */
    public static function limited(?User $user): bool
    {
        return $user && ! $user->isSuperAdmin() && ! app(AccessControl::class)->hasAllAreas($user, 'areas.view');
    }

    /** The area being worked in: the one last opened, or the only one assigned. */
    public static function current(?User $user): ?ConservationArea
    {
        $areas = self::areas($user);
        $id = (int) session(self::SESSION);

        return $areas->firstWhere('id', $id) ?? ($areas->count() === 1 ? $areas->first() : null);
    }

    public static function remember(ConservationArea $area): void
    {
        session([self::SESSION => $area->id]);
    }

    /** Where "Home" goes: the area workspace for people limited to areas, else the overview. */
    public static function home(?User $user): string
    {
        $area = self::limited($user) ? self::current($user) : null;

        return $area ? route('admin.areas.dashboard', $area) : route('admin.dashboard');
    }

    public static function flush(): void
    {
        foreach (array_keys(request()->attributes->all()) as $key) {
            if (str_starts_with($key, 'workspace.areas.')) {
                request()->attributes->remove($key);
            }
        }
    }
}

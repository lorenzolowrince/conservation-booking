<?php

namespace App\Analytics\Access;

use App\Analytics\Models\Website;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may see and change which website's analytics. Checked on the server
 * for every page and action (route gates and query scoping), never only by
 * hiding links.
 *
 * - Central administrators ("Website analytics: Create", and Super Admins)
 *   see every website, register websites and decide who sees which.
 * - Everyone else sees only the websites assigned to them, as a Website
 *   administrator (may change settings, with "Edit") or an Analytics viewer
 *   (read only), and only while their role has "Website analytics: View".
 */
class WebsiteAccess
{
    public const ROLES = [
        'admin' => 'Website administrator',
        'viewer' => 'Analytics viewer',
    ];

    /** @var array<string, ?string> */
    private array $roles = [];

    public function __construct(private readonly AccessControl $acl) {}

    public function seesAll(?User $user): bool
    {
        return $this->acl->allows($user, 'analytics.create');
    }

    /** The user's role on this website: 'admin', 'viewer' or null. */
    public function roleOn(?User $user, Website $website): ?string
    {
        if (! $user) {
            return null;
        }

        return $this->roles[$user->id.':'.$website->id] ??= DB::table('analytics_website_user')
            ->where('user_id', $user->id)->where('website_id', $website->id)->value('role');
    }

    /** Websites this user may see. */
    public function websites(?User $user): Builder
    {
        $query = Website::query();
        if ($this->seesAll($user)) {
            return $query;
        }
        if (! $this->acl->allows($user, 'analytics.view')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', DB::table('analytics_website_user')->where('user_id', $user->id)->select('website_id'));
    }

    public function canView(?User $user, Website $website): bool
    {
        return $this->acl->allows($user, 'analytics.view')
            && ($this->seesAll($user) || $this->roleOn($user, $website) !== null);
    }

    public function canEdit(?User $user, Website $website): bool
    {
        return $this->acl->allows($user, 'analytics.edit')
            && ($this->seesAll($user) || $this->roleOn($user, $website) === 'admin');
    }

    public function canExport(?User $user, Website $website): bool
    {
        return $this->acl->allows($user, 'analytics.export') && $this->canView($user, $website);
    }

    public function canManageAccess(?User $user, Website $website): bool
    {
        return $this->seesAll($user) && $this->acl->allows($user, 'analytics.edit');
    }

    public function canArchive(?User $user, Website $website): bool
    {
        return $this->seesAll($user) && $this->acl->allows($user, 'analytics.delete');
    }
}

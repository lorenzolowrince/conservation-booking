<?php

namespace App\Analytics\Http\Admin;

use App\Analytics\Access\InstallChecker;
use App\Analytics\Access\WebsiteAccess;
use App\Analytics\Models\Organisation;
use App\Analytics\Models\PageView;
use App\Analytics\Models\Session;
use App\Analytics\Models\Website;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AccessControl;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin > Websites: register websites, their tracking IDs and settings,
 * installation checks and who may see each website. Every action is
 * authorised by the analytics-website.* gates (AnalyticsServiceProvider).
 */
class WebsiteController
{
    public function __construct(private readonly WebsiteAccess $access) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['current', 'archived', 'all'], true) ? $request->query('status') : 'current';
        $search = trim((string) $request->query('q'));

        $websites = $this->access->websites($request->user())
            ->when($status === 'current', fn ($q) => $q->whereNull('archived_at'))
            ->when($status === 'archived', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%")->orWhere('tracking_id', $search)))
            ->withCount(['pageViews as views_7d' => fn ($q) => $q->where('viewed_at', '>=', now()->subDays(7))])
            ->orderByDesc('is_own_site')->orderBy('name')
            ->get();

        $roles = DB::table('analytics_website_user')->where('user_id', $request->user()->id)->pluck('role', 'website_id');

        return view('admin.analytics.websites.index', [
            'websites' => $websites,
            'status' => $status,
            'search' => $search,
            'roles' => $roles,
            'seesAll' => $this->access->seesAll($request->user()),
        ]);
    }

    public function create(): View
    {
        return view('admin.analytics.websites.form', [
            'website' => new Website(['timezone' => 'Asia/Kuala_Lumpur', 'settings' => ['consent' => 'ask']]),
            'owners' => $this->panelUsers(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        $website = Website::create($data + [
            'organisation_id' => Organisation::query()->value('id') ?? Organisation::create(['name' => 'Default organisation', 'slug' => 'default'])->id,
            'tracking_id' => Website::generateTrackingId(),
            'is_active' => true,
        ]);
        $this->saveLogo($request, $website);

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, $website, "Registered website {$website->name} for analytics ({$website->tracking_id})");

        return redirect()->route('admin.websites.show', $website)
            ->with('success', 'Website registered. Copy the tracking snippet below into its pages.');
    }

    public function show(Request $request, Website $website, AccessControl $acl): View
    {
        $user = $request->user();
        $since = now()->subDays(7);

        $assigned = $this->access->canManageAccess($user, $website)
            ? $website->users()->orderBy('name')->get()
            : collect();
        $candidates = $this->access->canManageAccess($user, $website)
            ? $this->panelUsers()->reject(fn (User $u) => $u->isSuperAdmin() || $assigned->contains('id', $u->id))->values()
            : collect();

        return view('admin.analytics.websites.show', [
            'website' => $website->load('owner'),
            'stats' => [
                'views_7d' => PageView::where('website_id', $website->id)->where('viewed_at', '>=', $since)->count(),
                'visits_7d' => Session::where('website_id', $website->id)->where('started_at', '>=', $since)->count(),
                'bots_7d' => (int) DB::table('analytics_daily_filtered')->where('website_id', $website->id)->where('date', '>=', $since->toDateString())->sum('hits'),
            ],
            'recent' => PageView::query()
                ->where('analytics_page_views.website_id', $website->id)
                ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_page_views.session_id')
                ->orderByDesc('analytics_page_views.id')
                ->limit(10)
                ->get(['analytics_page_views.path', 'analytics_page_views.viewed_at', 'analytics_sessions.country', 'analytics_sessions.device', 'analytics_sessions.browser', 'analytics_sessions.source_type']),
            'assigned' => $assigned,
            'candidates' => $candidates,
            'withoutView' => $assigned->merge($candidates)->reject(fn (User $u) => $acl->allows($u, 'analytics.view'))->pluck('id')->all(),
            'can' => [
                'edit' => $this->access->canEdit($user, $website),
                'access' => $this->access->canManageAccess($user, $website),
                'archive' => $this->access->canArchive($user, $website),
            ],
            'myRole' => $this->access->roleOn($user, $website),
            'check' => session('install_check'),
        ]);
    }

    public function edit(Website $website): View
    {
        return view('admin.analytics.websites.form', [
            'website' => $website,
            'owners' => $this->panelUsers(),
        ]);
    }

    public function update(Request $request, Website $website): RedirectResponse
    {
        $data = $this->validated($request, $website);
        if (! $this->access->seesAll($request->user())) {
            unset($data['owner_user_id']); // the owner is set by central administrators
        }

        $website->fill($data);
        $changes = array_keys($website->getDirty());
        $website->save();
        $logoChanged = $this->saveLogo($request, $website);

        if ($changes || $logoChanged) {
            ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $website, "Changed analytics settings of website {$website->name}",
                ['fields' => array_values(array_merge($changes, $logoChanged ? ['logo'] : []))]);
        }

        return redirect()->route('admin.websites.show', $website)->with('success', 'Website settings saved.');
    }

    public function toggle(Website $website): RedirectResponse
    {
        abort_if($website->archived_at !== null, 422, 'Restore the website first.');

        $website->update(['is_active' => ! $website->is_active]);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $website,
            ($website->is_active ? 'Resumed' : 'Paused')." analytics tracking for website {$website->name}");

        return back()->with('success', $website->is_active
            ? 'Tracking resumed: visits are counted again.'
            : 'Tracking paused: visits to this website are not counted until you resume it.');
    }

    public function regenerate(Website $website): RedirectResponse
    {
        $old = $website->tracking_id;
        $website->update(['tracking_id' => Website::generateTrackingId()]);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $website,
            "Regenerated the tracking ID of website {$website->name}", ['tracking_id' => [$old, $website->tracking_id]]);

        return back()->with('success', $website->is_own_site
            ? 'New tracking ID created. This site uses it automatically.'
            : 'New tracking ID created. The old one no longer works: paste the new snippet into the website now.');
    }

    public function check(Website $website, InstallChecker $checker): RedirectResponse
    {
        return back()->with('install_check', $checker->check($website) + ['at' => now()->toIso8601String()]);
    }

    public function archive(Website $website): RedirectResponse
    {
        abort_if($website->is_own_site, 422, 'This site cannot be archived; pause its tracking instead.');

        $website->update(['archived_at' => now(), 'is_active' => false]);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $website, "Archived website {$website->name} (tracking stopped, data kept)");

        return redirect()->route('admin.websites.show', $website)->with('success', 'Website archived. Its data is kept; tracking has stopped.');
    }

    public function restore(Website $website): RedirectResponse
    {
        $website->update(['archived_at' => null]);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $website, "Restored archived website {$website->name}");

        return back()->with('success', 'Website restored. Tracking is still paused: resume it when the snippet is in place.');
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        abort_if($website->is_own_site, 422, 'This site cannot be deleted.');
        abort_if($website->archived_at === null, 422, 'Archive the website before deleting it.');
        $request->validate(['confirm_name' => ['required', 'string', Rule::in([$website->name])]], [
            'confirm_name.in' => 'Type the website name exactly as shown to confirm.',
        ]);

        $name = $website->name;
        $counts = ['visits' => $website->sessions()->count(), 'page_views' => $website->pageViews()->count()];
        ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, $website, "Deleted website {$name} and all its analytics data", $counts);

        if ($website->logo_path) {
            Storage::disk('public')->delete($website->logo_path);
        }
        $website->delete(); // visitors, visits, page views, events and access go with it (cascade)

        return redirect()->route('admin.websites.index')->with('success', "Website {$name} and all its analytics data were deleted.");
    }

    // ---- who may see the website ----------------------------------------

    public function assign(Request $request, Website $website): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($this->panelUsers()->pluck('id'))],
            'role' => ['required', Rule::in(array_keys(WebsiteAccess::ROLES))],
        ]);
        $user = User::findOrFail($data['user_id']);

        $website->users()->syncWithoutDetaching([$user->id => ['role' => $data['role'], 'assigned_by' => $request->user()->id]]);
        ActivityLog::record(ActivityLog::ACTION_USER_PERMISSIONS_CHANGED, $website,
            "Gave {$user->name} access to website {$website->name} as ".WebsiteAccess::ROLES[$data['role']]);

        return back()->with('success', "{$user->name} can now see {$website->name}.");
    }

    public function unassign(Website $website, User $user): RedirectResponse
    {
        $website->users()->detach($user->id);
        ActivityLog::record(ActivityLog::ACTION_USER_PERMISSIONS_CHANGED, $website, "Removed {$user->name}'s access to website {$website->name}");

        return back()->with('success', "{$user->name} no longer has access to {$website->name}.");
    }

    // ---- helpers ----------------------------------------------------------

    private function validated(Request $request, ?Website $website): array
    {
        $request->merge(['allowed_domains' => $this->domainLines((string) $request->input('allowed_domains'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url:http,https', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:100'],
            'owner_user_id' => ['nullable', 'integer', Rule::in($this->panelUsers()->pluck('id'))],
            'allowed_domains' => ['array', 'max:20'],
            'allowed_domains.*' => ['string', 'max:190', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'consent' => ['required', Rule::in(array_keys(Website::CONSENT_MODES))],
            'retention_months' => ['required', 'integer', 'min:1', 'max:60'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'allowed_domains.*.regex' => 'Allowed domains must be domain names such as example.com or *.example.com (no https:// or paths).',
        ]);

        // The website's own domain is always allowed.
        $host = strtolower((string) parse_url($data['url'], PHP_URL_HOST));
        $domains = array_values(array_unique(array_merge([$host], $data['allowed_domains'])));

        return [
            'name' => $data['name'],
            'url' => rtrim($data['url'], '/'),
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'allowed_domains' => $domains,
            'timezone' => $data['timezone'],
            'settings' => array_merge((array) $website?->settings, [
                'consent' => $data['consent'],
                'retention_months' => (int) $data['retention_months'],
            ]),
        ];
    }

    /** @return list<string> */
    private function domainLines(string $text): array
    {
        $lines = preg_split('/[\s,]+/', strtolower($text)) ?: [];
        $lines = array_map(fn ($l) => preg_replace('#^https?://#', '', rtrim(trim($l), '/')), $lines);

        return array_values(array_unique(array_filter($lines)));
    }

    private function saveLogo(Request $request, Website $website): bool
    {
        if ($request->hasFile('logo')) {
            $old = $website->logo_path;
            $website->update(['logo_path' => $request->file('logo')->store('analytics/logos', 'public')]);
            if ($old) {
                Storage::disk('public')->delete($old);
            }

            return true;
        }
        if ($request->boolean('remove_logo') && $website->logo_path) {
            Storage::disk('public')->delete($website->logo_path);
            $website->update(['logo_path' => null]);

            return true;
        }

        return false;
    }

    /** Active admin-panel users, for owner and access lists. */
    private function panelUsers()
    {
        $acl = app(AccessControl::class);

        return once(fn () => User::query()->where(fn ($q) => $q->whereNull('is_active')->orWhere('is_active', true))->orderBy('name')->get(['id', 'name', 'email', 'role'])
            ->filter(fn (User $u) => $acl->isPanelRole($u->role))->values());
    }
}

<?php

namespace Tests\Feature\Analytics;

use App\Analytics\Models\PageView;
use App\Analytics\Models\Session;
use App\Analytics\Models\Website;
use App\Analytics\Tracking\GeoLookup;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteManagementTest extends TestCase
{
    use RefreshDatabase;

    private Website $a;

    private Website $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(GeoLookup::class, new GeoLookup(''));
        $this->a = $this->website('site-a.test', 'Site A');
        $this->b = $this->website('site-b.test', 'Site B');
    }

    private function website(string $domain, string $name): Website
    {
        return Website::create([
            'organisation_id' => DB::table('analytics_organisations')->value('id') ?? DB::table('analytics_organisations')->insertGetId(['name' => 'Org', 'slug' => 'org']),
            'name' => $name,
            'url' => 'https://'.$domain,
            'tracking_id' => Website::generateTrackingId(),
            'allowed_domains' => [$domain],
        ]);
    }

    private function user(string $role, array $access = []): User
    {
        $user = User::factory()->create(['role' => $role]);
        foreach ($access as $websiteId => $siteRole) {
            DB::table('analytics_website_user')->insert(['website_id' => $websiteId, 'user_id' => $user->id, 'role' => $siteRole]);
        }

        return $user;
    }

    private function hit(Website $site): int
    {
        return $this->call('POST', '/a/event', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'REMOTE_ADDR' => '198.51.100.7',
        ], json_encode(['s' => $site->tracking_id, 'k' => 'pv', 'u' => $site->url.'/']))->status();
    }

    public function test_central_administrators_see_and_register_every_website(): void
    {
        $super = $this->user('super_admin');

        $this->actingAs($super)->get(route('admin.websites.index'))->assertOk()
            ->assertSee('Site A')->assertSee('Site B')->assertSee('Register website');

        $this->actingAs($super)->post(route('admin.websites.store'), [
            'name' => 'Partner Shop',
            'url' => 'https://shop.partner.test/',
            'allowed_domains' => "https://www.partner.test/\n*.partner.test",
            'timezone' => 'Asia/Kuala_Lumpur',
            'consent' => 'none',
            'retention_months' => 6,
        ])->assertRedirect();

        $site = Website::where('name', 'Partner Shop')->sole();
        $this->assertMatchesRegularExpression('/^TRK-[A-HJ-NP-Z2-9]{12}$/', $site->tracking_id);
        $this->assertSame(['shop.partner.test', 'www.partner.test', '*.partner.test'], $site->allowed_domains);
        $this->assertSame('https://shop.partner.test', $site->url);
        $this->assertSame(6, $site->retentionMonths());
        $this->assertStringContainsString('data-consent="none"', $site->snippet());
        $this->assertTrue(ActivityLog::where('subject_type', Website::class)->where('subject_id', $site->id)->exists());

        $this->actingAs($super)->get(route('admin.websites.show', $site))->assertOk()
            ->assertSee($site->tracking_id)->assertSee('data-site-id=', false);
    }

    public function test_bad_domains_are_refused(): void
    {
        $this->actingAs($this->user('super_admin'))->post(route('admin.websites.store'), [
            'name' => 'X', 'url' => 'https://x.test', 'allowed_domains' => "x.test/path\nnot a domain!",
            'timezone' => 'UTC', 'consent' => 'ask', 'retention_months' => 13,
        ])->assertSessionHasErrors('allowed_domains.0');
    }

    public function test_website_administrators_only_see_and_change_their_own_websites(): void
    {
        $owner = $this->user('admin');
        $this->a->update(['owner_user_id' => $owner->id]);
        $admin = $this->user('admin', [$this->a->id => 'admin']);

        $this->actingAs($admin)->get(route('admin.websites.index'))->assertOk()
            ->assertSee('Site A')->assertDontSee('Site B')->assertDontSee('Register website');

        $this->actingAs($admin)->get(route('admin.websites.show', $this->a))->assertOk();
        $this->actingAs($admin)->get(route('admin.websites.show', $this->b))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.websites.edit', $this->b))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.websites.toggle', $this->b))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.websites.regenerate', $this->b))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.websites.update', $this->a), [
            'name' => 'Site A renamed', 'url' => 'https://site-a.test', 'allowed_domains' => 'site-a.test',
            'timezone' => 'Asia/Singapore', 'consent' => 'ask', 'retention_months' => 13,
            'owner_user_id' => $admin->id,
        ])->assertRedirect();
        $this->a->refresh();
        $this->assertSame('Site A renamed', $this->a->name);
        $this->assertSame($owner->id, $this->a->owner_user_id, 'Only central administrators set the owner');

        // Not a central administrator: no registering, archiving or access changes.
        $this->actingAs($admin)->get(route('admin.websites.create'))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.websites.archive', $this->a))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.websites.users.store', $this->a), ['user_id' => $admin->id, 'role' => 'admin'])->assertForbidden();
    }

    public function test_analytics_viewers_can_look_but_not_change_anything(): void
    {
        $viewer = $this->user('viewer', [$this->a->id => 'viewer']);

        $this->actingAs($viewer)->get(route('admin.websites.show', $this->a))->assertOk()->assertDontSee('Check installation');
        $this->actingAs($viewer)->get(route('admin.websites.show', $this->b))->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.websites.edit', $this->a))->assertForbidden();
        $this->actingAs($viewer)->patch(route('admin.websites.toggle', $this->a))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.websites.regenerate', $this->a))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.websites.check', $this->a))->assertForbidden();

        // An admin given only viewer access is read-only on that website too.
        $admin = $this->user('admin', [$this->a->id => 'viewer']);
        $this->actingAs($admin)->get(route('admin.websites.edit', $this->a))->assertForbidden();
    }

    public function test_access_needs_both_the_permission_and_an_assignment(): void
    {
        // Staff have no "Website analytics" permission: an assignment alone is not enough.
        $staff = $this->user('staff', [$this->a->id => 'admin']);
        $this->actingAs($staff)->get(route('admin.websites.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.websites.show', $this->a))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertDontSee('Websites &amp; Analytics', false);

        // An admin with the permission but no assignment sees nothing.
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.websites.index'))->assertOk()
            ->assertSee('No websites have been shared with you yet')->assertDontSee('Site A');
        $this->actingAs($admin)->get(route('admin.websites.show', $this->a))->assertForbidden();

        $this->actingAs($this->user('user'))->get(route('admin.websites.index'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.websites.index'))->assertRedirect(route('login'));
    }

    public function test_central_administrators_manage_who_sees_a_website(): void
    {
        $super = $this->user('super_admin');
        $person = $this->user('viewer');

        $this->actingAs($super)->post(route('admin.websites.users.store', $this->a), ['user_id' => $person->id, 'role' => 'viewer'])->assertRedirect();
        $this->actingAs($person)->get(route('admin.websites.show', $this->a))->assertOk();

        $this->actingAs($super)->delete(route('admin.websites.users.destroy', [$this->a, $person]))->assertRedirect();
        $this->actingAs($person)->get(route('admin.websites.show', $this->a))->assertForbidden();

        // Customers cannot be given access.
        $customer = $this->user('user');
        $this->actingAs($super)->post(route('admin.websites.users.store', $this->a), ['user_id' => $customer->id, 'role' => 'viewer'])
            ->assertSessionHasErrors('user_id');

        $this->assertSame(2, ActivityLog::where('action', ActivityLog::ACTION_USER_PERMISSIONS_CHANGED)->where('subject_id', $this->a->id)->count());
    }

    public function test_pausing_and_regenerating_control_what_the_endpoint_accepts(): void
    {
        $super = $this->user('super_admin');
        $old = $this->a->tracking_id;

        $this->actingAs($super)->patch(route('admin.websites.toggle', $this->a));
        $this->assertSame(404, $this->hit($this->a->refresh()));
        $this->actingAs($super)->patch(route('admin.websites.toggle', $this->a));
        $this->assertSame(202, $this->hit($this->a->refresh()));

        $this->actingAs($super)->post(route('admin.websites.regenerate', $this->a));
        $this->a->refresh();
        $this->assertNotSame($old, $this->a->tracking_id);
        $this->assertSame(404, $this->hit(new Website(['tracking_id' => $old, 'url' => 'https://site-a.test'])));
        $this->assertSame(202, $this->hit($this->a));
    }

    public function test_archiving_keeps_data_and_deleting_removes_all_of_it(): void
    {
        $super = $this->user('super_admin');
        $this->hit($this->a);
        $this->hit($this->b);

        $this->actingAs($super)->delete(route('admin.websites.destroy', $this->a), ['confirm_name' => 'Site A'])->assertStatus(422);

        $this->actingAs($super)->patch(route('admin.websites.archive', $this->a))->assertRedirect();
        $this->a->refresh();
        $this->assertNotNull($this->a->archived_at);
        $this->assertSame(404, $this->hit($this->a));
        $this->actingAs($super)->get(route('admin.websites.index'))->assertDontSee('Site A');
        $this->actingAs($super)->get(route('admin.websites.index', ['status' => 'archived']))->assertSee('Site A');

        $this->actingAs($super)->delete(route('admin.websites.destroy', $this->a), ['confirm_name' => 'site a'])->assertSessionHasErrors('confirm_name');
        $this->actingAs($super)->delete(route('admin.websites.destroy', $this->a), ['confirm_name' => 'Site A'])->assertRedirect(route('admin.websites.index'));

        $this->assertNull(Website::find($this->a->id));
        $this->assertSame(0, Session::where('website_id', $this->a->id)->count());
        $this->assertSame(1, Session::where('website_id', $this->b->id)->count(), "Other websites' data is untouched");
        $this->assertSame(1, PageView::count());
    }

    public function test_this_site_cannot_be_archived_or_deleted(): void
    {
        $own = Website::where('is_own_site', true)->first() ?? tap($this->a)->update(['is_own_site' => true]);
        $super = $this->user('super_admin');

        $this->actingAs($super)->patch(route('admin.websites.archive', $own))->assertStatus(422);
        $this->actingAs($super)->delete(route('admin.websites.destroy', $own), ['confirm_name' => $own->name])->assertStatus(422);
    }

    public function test_installation_check(): void
    {
        $super = $this->user('super_admin');
        $site = $this->website('93.184.215.14', 'By IP');
        $site->update(['url' => 'http://93.184.215.14']);

        Http::fake(['93.184.215.14*' => Http::sequence()
            ->push('<html><head><script defer src="/a/script.js" data-site-id="'.$site->tracking_id.'"></script></head></html>')
            ->push('<html><script data-site-id="TRK-ABCDEFGHJKLM"></script></html>')
            ->push('<html>nothing here</html>')
            ->push('', 500)]);

        foreach (['found', 'wrong_id', 'missing', 'unreachable'] as $expected) {
            $this->actingAs($super)->post(route('admin.websites.check', $site))->assertSessionHas('install_check.status', $expected);
        }

        // Private network addresses are never fetched.
        $site->update(['url' => 'http://127.0.0.1:8080']);
        $this->actingAs($super)->post(route('admin.websites.check', $site))->assertSessionHas('install_check.status', 'unreachable');
        Http::assertSentCount(4);
    }

    public function test_the_menu_and_roles_screen_include_website_analytics(): void
    {
        $this->actingAs($this->user('super_admin'))->get(route('admin.dashboard'))->assertSee('Websites &amp; Analytics', false);
        $this->actingAs($this->user('admin'))->get(route('admin.dashboard'))->assertSee('Websites &amp; Analytics', false);
        $this->assertTrue(DB::table('permissions')->where('key', 'analytics.create')->exists());
    }
}

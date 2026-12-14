<?php

namespace Tests\Feature;

use App\Console\Commands\ChangelogExportCommand;
use App\Models\ActivityLog;
use App\Models\ChangelogEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** System Changelog (docs/system-changelog.md). */
class ChangelogTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 on Wednesday 16 Dec 2026 in Malaysia.
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00', 'Asia/Kuala_Lumpur'));
        $this->file = tempnam(sys_get_temp_dir(), 'chg');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function commit(string $hashChar, string $subject, string $body = '', string $date = '2026-12-15T10:00:00+08:00', array $extra = []): array
    {
        return array_merge(['hash' => str_repeat($hashChar, 40), 'author' => 'Dev', 'date' => $date, 'subject' => $subject,
            'body' => $body, 'files' => 3, 'insertions' => 10, 'deletions' => 2], $extra);
    }

    private function sync(array $commits, array $options = []): string
    {
        file_put_contents($this->file, json_encode($commits));
        $this->artisan('changelog:sync', ['file' => $this->file] + $options)->assertSuccessful();

        return '';
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function entry(array $attrs = []): ChangelogEntry
    {
        return ChangelogEntry::create($attrs + [
            'source' => 'manual', 'committed_at' => Carbon::parse('2026-12-15 02:00:00', 'UTC'),
            'title' => 'Something changed', 'summary' => 'Something changed', 'category' => 'feature',
        ]);
    }

    public function test_the_page_needs_changelog_view(): void
    {
        $this->entry();
        $this->actingAs($this->user('super_admin'))->get(route('admin.changelog.index'))->assertOk()
            ->assertSee('System Changelog')->assertSee('Something changed')->assertSee('Add manual entry');
        $this->actingAs($this->user('admin'))->get(route('admin.changelog.index'))->assertOk()->assertDontSee('Add manual entry');
        $this->actingAs($this->user('staff'))->get(route('admin.changelog.index'))->assertForbidden();
        $this->actingAs($this->user('viewer'))->get(route('admin.changelog.index'))->assertForbidden();
    }

    public function test_export_parses_git_log_output(): void
    {
        $out = "\x1e" . str_repeat('a', 40) . "\x1fDev\x1f2026-12-15T10:00:00+08:00\x1fAdd things\x1fBody line\n\nChangelog: Things added\x1f\n\n5\t1\tapp/A.php\n-\t-\tpublic/logo.png\n3\t0\tdocs/x.md\n"
            . "\x1e" . str_repeat('b', 40) . "\x1fDev\x1f2026-12-14T09:00:00+08:00\x1fFix typo\x1f\x1f\n\n1\t1\tREADME.md\n";
        $rows = ChangelogExportCommand::parse($out);

        $this->assertCount(2, $rows);
        $this->assertSame(['files' => 3, 'insertions' => 8, 'deletions' => 1], array_intersect_key($rows[0], ['files' => 1, 'insertions' => 1, 'deletions' => 1]));
        $this->assertStringContainsString('Changelog: Things added', $rows[0]['body']);
        $this->assertSame('Fix typo', $rows[1]['subject']);
    }

    public function test_sync_reads_trailers_and_cleans_the_description(): void
    {
        $this->sync([
            $this->commit('a', 'Add the receipt upload page', "Guests upload proof of payment.\n\nChangelog: Guests can upload payment receipts\nChangelog-Category: Security\nCo-Authored-By: Claude <noreply@anthropic.com>"),
            $this->commit('b', 'Fix the bookings list layout', "Changelog-Category: Rocket Science\nSigned-off-by: Dev"),
            $this->commit('c', 'Tidy the test helpers', "Changelog-Audience: internal"),
        ]);

        $a = ChangelogEntry::where('commit_hash', str_repeat('a', 40))->sole();
        $this->assertSame('Guests can upload payment receipts', $a->summary);
        $this->assertSame('security', $a->category);
        $this->assertSame('Guests upload proof of payment.', $a->description);
        $this->assertSame('Guests can upload payment receipts', $a->display_title);
        $this->assertSame('aaaaaaa', $a->short_hash);
        $this->assertSame('2026-12-15 02:00:00', $a->committed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('10:00', $a->local_committed_at->format('H:i'));

        $b = ChangelogEntry::where('commit_hash', str_repeat('b', 40))->sole();
        $this->assertSame('bug_fix', $b->category); // the unknown category is ignored
        $this->assertNull($b->description);
        $this->assertNull($b->summary);

        $c = ChangelogEntry::where('commit_hash', str_repeat('c', 40))->sole();
        $this->assertTrue($c->internal);
        $this->assertTrue($c->hidden);
    }

    public function test_resync_keeps_staff_edits_and_refreshes_git_facts(): void
    {
        $this->sync([$this->commit('a', 'Add a page', 'Changelog: From the commit')]);
        $row = ChangelogEntry::sole();
        $row->update(['summary' => 'Written by staff', 'category' => 'improvement', 'category_edited' => true, 'hidden' => true]);

        $this->sync([$this->commit('a', 'Add a page (amended)', "New body\nChangelog: Changed in git", extra: ['insertions' => 99])]);

        $row->refresh();
        $this->assertSame('Add a page (amended)', $row->title);
        $this->assertSame('New body', $row->description);
        $this->assertSame(99, $row->insertions);
        $this->assertSame('Written by staff', $row->summary);
        $this->assertSame('improvement', $row->category);
        $this->assertTrue($row->hidden);

        // A blank summary is filled; an unedited category follows the commit.
        $this->sync([$this->commit('d', 'Add a thing')]);
        $this->sync([$this->commit('d', 'Fix a thing', 'Changelog: Thing fixed')]);
        $d = ChangelogEntry::where('commit_hash', str_repeat('d', 40))->sole();
        $this->assertSame('Thing fixed', $d->summary);
        $this->assertSame('bug_fix', $d->category);
    }

    public function test_deployed_stamps_only_new_rows_and_not_the_first_import(): void
    {
        $this->sync([$this->commit('a', 'Add one'), $this->commit('b', 'Add two')], ['--deployed' => true]);
        $this->assertSame(0, ChangelogEntry::whereNotNull('deployed_at')->count(), 'The first import is the backfill.');

        $this->sync([$this->commit('a', 'Add one'), $this->commit('b', 'Add two'), $this->commit('c', 'Add three')], ['--deployed' => true, '--batch' => 'deploy-42']);
        $this->assertSame(['ccccccc'], ChangelogEntry::whereNotNull('deployed_at')->get()->pluck('short_hash')->all());
        $this->assertSame('deploy-42', ChangelogEntry::where('commit_hash', str_repeat('c', 40))->value('deploy_batch'));
        $this->assertNull(ChangelogEntry::where('commit_hash', str_repeat('a', 40))->value('deploy_batch'));
    }

    public function test_periods_breakdown_and_hidden_rows(): void
    {
        $at = fn (string $local) => Carbon::parse($local, 'Asia/Kuala_Lumpur')->utc();
        $this->entry(['committed_at' => $at('2026-12-16 07:30'), 'category' => 'bug_fix']);        // today, early (UTC: 15 Dec)
        $this->entry(['committed_at' => $at('2026-12-14 12:00'), 'category' => 'feature']);        // Monday this week
        $this->entry(['committed_at' => $at('2026-12-02 12:00'), 'category' => 'feature']);        // this month
        $this->entry(['committed_at' => $at('2026-03-02 12:00'), 'category' => 'improvement']);    // this year
        $this->entry(['committed_at' => $at('2025-06-01 12:00'), 'category' => 'feature']);        // last year
        $this->entry(['committed_at' => $at('2026-12-16 08:00'), 'category' => 'feature', 'hidden' => true]);
        $admin = $this->user('super_admin');

        $tiles = \App\Services\ChangelogReport::tiles();
        $this->assertSame(['Today' => 1, 'This week' => 2, 'This month' => 3, 'This year' => 4, 'All time' => 5], $tiles);

        $day = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'day', 'date' => '2026-12-16']));
        $this->assertSame(1, $day->viewData('summary')['total']);
        $this->assertSame(1, $day->viewData('summary')['by_category']['bug_fix']);

        $week = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'week', 'date' => '2026-12-17']));
        $this->assertSame(2, $week->viewData('summary')['total']);
        $this->assertSame('day', $week->viewData('breakdown')['unit']);
        $this->assertCount(7, $week->viewData('breakdown')['rows']);

        $month = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'month', 'date' => '2026-12-01']));
        $this->assertSame('week', $month->viewData('breakdown')['unit']);
        $this->assertSame('1 Dec – 6 Dec', $month->viewData('breakdown')['rows'][0]['label']);
        $this->assertSame(3, $month->viewData('breakdown')['total']);

        $year = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'year', 'date' => '2026-05-05']));
        $this->assertSame('month', $year->viewData('breakdown')['unit']);
        $this->assertCount(12, $year->viewData('breakdown')['rows']);
        $this->assertSame(4, $year->viewData('summary')['total']);
        $this->assertSame(1, $year->viewData('breakdown')['rows'][2]['total']); // March

        // A reversed range is swapped; invalid dates fall back to the default.
        $range = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'range', 'from' => '2026-12-31', 'to' => '2026-12-01']));
        $this->assertSame('2026-12-01', $range->viewData('report')->from->toDateString());
        $this->assertSame(3, $range->viewData('summary')['total']);
        $bad = $this->actingAs($admin)->get(route('admin.changelog.index', ['period' => 'day', 'date' => '2026-02-31']));
        $this->assertSame('2026-12-16', $bad->viewData('report')->anchor->toDateString());

        // Search and category narrow the list and the figures.
        $this->entry(['committed_at' => $at('2026-12-15 12:00'), 'summary' => 'Receipt upload', 'title' => 'Receipt upload', 'category' => 'feature']);
        $search = $this->actingAs($admin)->get(route('admin.changelog.index', ['q' => 'receipt']));
        $this->assertSame(1, $search->viewData('summary')['total']);
        $cat = $this->actingAs($admin)->get(route('admin.changelog.index', ['category' => 'bug_fix']));
        $this->assertSame(1, $cat->viewData('summary')['total']);
    }

    public function test_show_hidden_is_only_for_editors(): void
    {
        $this->entry(['summary' => 'Secret thing', 'title' => 'Secret thing', 'hidden' => true]);
        $this->entry(['summary' => 'Public thing', 'title' => 'Public thing']);

        $this->actingAs($this->user('admin'))->get(route('admin.changelog.index', ['show_hidden' => 1]))
            ->assertSee('Public thing')->assertDontSee('Secret thing');
        $page = $this->actingAs($this->user('super_admin'))->get(route('admin.changelog.index', ['show_hidden' => 1]));
        $page->assertSee('Secret thing')->assertSee('Public thing');
        $this->assertSame(1, $page->viewData('summary')['total'], 'Hidden rows are shown but never counted.');
    }

    public function test_editors_add_edit_and_delete_manual_entries(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.changelog.store'), [
            'date' => '2026-12-14', 'summary' => 'Reservations mailbox added to enquiry alerts', 'category' => 'data_ops', 'description' => 'Server setting.',
        ])->assertRedirect();

        $e = ChangelogEntry::sole();
        $this->assertSame('manual', $e->source);
        $this->assertSame('09:00', $e->local_committed_at->format('H:i'));
        $this->assertSame($admin->name, $e->author_name);
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_CHANGELOG_CREATED)->exists());

        $this->actingAs($admin)->patch(route('admin.changelog.update', $e), ['summary' => 'Mailbox added', 'category' => 'infrastructure', 'description' => '', 'hidden' => 0])->assertSessionHas('success');
        $e->refresh();
        $this->assertSame('Mailbox added', $e->title);
        $this->assertTrue($e->category_edited);
        $log = ActivityLog::where('action', ActivityLog::ACTION_CHANGELOG_UPDATED)->sole();
        $this->assertSame(['category' => 'data_ops'], array_intersect_key($log->changes['before'], ['category' => 1]));
        $this->assertSame('infrastructure', $log->changes['after']['category']);

        $this->actingAs($admin)->delete(route('admin.changelog.destroy', $e))->assertSessionHas('success');
        $this->assertSame(0, ChangelogEntry::count());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_CHANGELOG_DELETED)->exists());

        $this->actingAs($admin)->post(route('admin.changelog.store'), ['date' => '2026-02-31', 'summary' => '', 'category' => 'nope'])
            ->assertSessionHasErrors(['date', 'summary', 'category']);
    }

    public function test_git_entries_cannot_be_deleted_but_can_be_edited_and_hidden(): void
    {
        $this->sync([$this->commit('a', 'Add a page')]);
        $git = ChangelogEntry::sole();
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->delete(route('admin.changelog.destroy', $git))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.changelog.update', $git), ['summary' => '', 'category' => 'improvement', 'hidden' => 1]);
        $git->refresh();
        $this->assertTrue($git->hidden);
        $this->assertTrue($git->category_edited);
        $this->assertSame('Add a page', $git->title);
    }

    public function test_view_only_users_cannot_change_anything(): void
    {
        $e = $this->entry();
        $admin = $this->user('admin'); // changelog.view only
        $this->actingAs($admin)->post(route('admin.changelog.store'), ['date' => '2026-12-14', 'summary' => 'x', 'category' => 'feature'])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.changelog.update', $e), ['summary' => 'x', 'category' => 'feature'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.changelog.destroy', $e))->assertForbidden();
        $this->assertSame(1, ChangelogEntry::count());
    }

    public function test_downloads(): void
    {
        $this->entry();
        $admin = $this->user('admin');

        $xlsx = $this->actingAs($admin)->get(route('admin.changelog.export', ['format' => 'xlsx', 'period' => 'month', 'date' => '2026-12-10']));
        $xlsx->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('System_Changelog_2026-12-01-2026-12-31.xlsx', $xlsx->headers->get('content-disposition'));

        $pdf = $this->actingAs($admin)->get(route('admin.changelog.export', ['format' => 'pdf']));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(2, ActivityLog::where('action', ActivityLog::ACTION_CHANGELOG_DOWNLOADED)->count());

        $this->actingAs($this->user('staff'))->get(route('admin.changelog.export', ['format' => 'pdf']))->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('subjects')]
    public function test_categorize(string $subject, string $expected): void
    {
        $this->assertSame($expected, ChangelogEntry::categorize($subject));
    }

    public static function subjects(): array
    {
        return [
            ['Fix the bookings list layout: close the summary tiles grid', 'bug_fix'],
            ['Hotfix for checkout', 'bug_fix'],
            ['Booking page showed a server error on Safari', 'bug_fix'],
            ['Stop the 500 on the calendar', 'bug_fix'],
            ['Deploy to Hostinger with maintenance mode', 'infrastructure'],
            ['Switch the PHP version handler', 'infrastructure'],
            ['Throttle the login form', 'security'],
            ['Send staff alerts one per recipient and stop retrying rejected addresses', 'feature'],
            ['Import bookings from Excel', 'data_ops'],
            ['Backfill payment records', 'data_ops'],
            ['Tests for the rate cards', 'tests_docs'],
            ['Docs: how to deploy', 'infrastructure'], // deploy wins: rules are ordered
            ['README tweaks', 'tests_docs'],
            ['Clearer wording on the enquiry form', 'improvement'],
            ['Rename tab titles to Borneo Refugia Adventure', 'improvement'],
            ['Add a clearer upload button', 'feature'], // "add" means it is new
            ['Manual payment: bank transfer, DuitNow QR and receipt upload', 'feature'],
            ['Show Borneo Refugia Adventure beside the logo', 'feature'],
        ];
    }
}

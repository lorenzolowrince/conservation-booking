<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The admin menu is grouped into sections; empty sections are hidden. */
class AdminMenuSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_every_section_in_order(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($super)->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['Dashboard Overview', '>Bookings<', 'Bookings &amp; Reservations', 'Guest Messages', 'Enquiries',
                'Areas &amp; Products', 'Conservation Areas', 'Visitor Rates', '>Reports<', 'Website Visits',
                'Users &amp; Access', 'Audit Log', '>System<', 'Backup'], false);
    }

    public function test_sections_can_be_opened_and_closed_and_the_current_one_stays_open(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $html = $this->actingAs($super)->get(route('admin.users.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-controls="nav-sec-bookings"', $html);
        $this->assertStringContainsString('onclick="adminNavToggle(this)"', $html);
        // Users & Access holds the current page, so no script may close it on load.
        $this->assertStringNotContainsString("indexOf('users-access')", $html);
        $this->assertStringContainsString("indexOf('bookings')", $html);
    }

    public function test_menu_keeps_its_scroll_position_across_page_loads(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $html = $this->actingAs($super)->get(route('admin.users.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<nav id="admin-nav"', $html);
        $this->assertStringContainsString("sessionStorage.getItem(key)", $html);
    }

    public function test_staff_do_not_see_sections_they_have_no_pages_in(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($staff)->get(route('admin.bookings.index'))->assertOk()
            ->assertSee('>Bookings<', false)
            ->assertDontSee('Users &amp; Access', false)
            ->assertDontSee('>System<', false);
    }
}

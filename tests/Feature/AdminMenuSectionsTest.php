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

    public function test_staff_do_not_see_sections_they_have_no_pages_in(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($staff)->get(route('admin.bookings.index'))->assertOk()
            ->assertSee('>Bookings<', false)
            ->assertDontSee('Users &amp; Access', false)
            ->assertDontSee('>System<', false);
    }
}

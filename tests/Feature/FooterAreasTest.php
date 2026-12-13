<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The footer's Areas list comes from the database: every active area, in the
 * admin sort order, so a new area appears there without a code change.
 */
class FooterAreasTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_lists_active_areas_in_sort_order_and_hides_inactive(): void
    {
        ConservationArea::factory()->create(['code' => 'ZZZ', 'short_name' => 'Zeta Studies Centre', 'slug' => 'zeta', 'sort_order' => 2, 'is_active' => true]);
        ConservationArea::factory()->create(['code' => 'AAA', 'short_name' => 'Alpha Studies Centre', 'slug' => 'alpha', 'sort_order' => 1, 'is_active' => true]);
        ConservationArea::factory()->create(['code' => 'HID', 'short_name' => 'Hidden Studies Centre', 'slug' => 'hidden', 'sort_order' => 0, 'is_active' => false]);

        $footer = strstr($this->get(route('about'))->assertOk()->getContent(), 'id="footer-areas"');

        $this->assertStringContainsString(route('areas.show', 'alpha'), $footer);
        $this->assertStringNotContainsString('Hidden Studies Centre', $footer);
        $this->assertLessThan(strpos($footer, 'Zeta Studies Centre'), strpos($footer, 'Alpha Studies Centre'));
    }
}

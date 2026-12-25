<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The photo WhatsApp, Facebook and others show when an area page is shared. */
class AreaShareImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_area_page_shares_the_photo_it_shows(): void
    {
        // An old file name with no uploaded photo behind it, and no photo at all: both show the default photo.
        foreach (['areas/dvca.jpg', null] as $i => $cover) {
            $area = ConservationArea::factory()->create(['slug' => "danum-$i", 'code' => 'DVCA', 'cover_image' => $cover, 'is_active' => true]);
            $this->get(route('areas.show', $area->slug))->assertOk()
                ->assertSee('property="og:image" content="'.asset('images/areas/danum-canopy-1280.webp').'"', false);
            $area->forceDelete();
        }
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The public navigation keeps every link, marks the current page, and can sit over dark page tops. */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_link_is_still_in_the_navigation(): void
    {
        $page = $this->get(route('about'))->assertOk();

        foreach (['destinations.index', 'areas.index', 'services', 'about', 'booking.create', 'booking.track',
                  'booking.payment', 'grievance.create', 'contact', 'enquiry.create', 'login', 'register', 'home'] as $route) {
            $page->assertSee('href="' . route($route) . '"', false);
        }

        $page->assertSee('Bookings &amp; help', false)
            ->assertSee('Grievance / Complaints')
            ->assertSee('Upload Receipt')
            ->assertSee('Plan your journey');
    }

    public function test_the_areas_page_gives_every_area_and_project_the_same_story(): void
    {
        // A main conservation area and a restoration project (not in config('areas.featured')).
        $main = strtoupper((string) (config('areas.featured')[0] ?? 'DVCA'));
        \App\Models\ConservationArea::factory()->create(['slug' => 'main-area', 'short_name' => 'Main Area', 'code' => $main, 'is_active' => true]);
        \App\Models\ConservationArea::factory()->create(['slug' => 'replant', 'short_name' => 'Replant Project', 'code' => 'ZZRP', 'is_active' => true]);

        $areas = \App\Models\ConservationArea::active()->get();
        $this->assertCount(1, $areas->reject(fn ($a) => $a->is_featured));

        $page = $this->get(route('areas.index'))->assertOk()
            ->assertSee('Conservation Areas &amp; Projects', false)
            ->assertDontSee('Rehabilitation &amp; restoration projects', false);

        foreach ($areas as $area) {
            $page->assertSee('Explore '.e($area->short_name), false)
                ->assertSee(e(route('enquiry.create', ['destination' => $area->slug, 'type' => 'conservation_trip'])), false);
            $offersBooking = \App\Services\Rates\BookingPricer::offeredTypes($area) !== [];
            $this->assertSame($offersBooking, str_contains($page->getContent(), 'Book a visit<span class="sr-only"> to '.e($area->short_name)));
        }
    }

    public function test_the_current_page_is_marked(): void
    {
        $about = $this->get(route('about'))->assertOk()->assertSee('class="nav-item is-active"', false);
        $this->assertMatchesRegularExpression('#href="' . preg_quote(route('about'), '#') . '"\s+aria-current="page"#', $about->getContent());

        // A page in the Bookings & Help menu marks the menu button too.
        $this->get(route('booking.track'))->assertOk()
            ->assertSee('class="nav-item gap-1 is-active"', false);
    }

    public function test_a_conservation_area_marks_destinations_and_a_project_marks_projects(): void
    {
        $main = strtoupper((string) config('areas.featured')[0]);
        \App\Models\ConservationArea::factory()->create(['slug' => 'main-area', 'code' => $main, 'is_active' => true]);
        \App\Models\ConservationArea::factory()->create(['slug' => 'replant', 'code' => 'ZZRP', 'is_active' => true]);
        $marked = function (string $url) {
            preg_match_all('#aria-current="page"\s+class="nav-item is-active">([^<]+)<#', $this->get($url)->assertOk()->getContent(), $m);

            return $m[1];
        };

        $this->assertSame(['Destinations'], $marked(route('areas.show', 'main-area')));
        $this->assertSame(['Projects'], $marked(route('areas.show', 'replant')));
        $this->assertSame(['Conservation'], $marked(route('services')));
        $this->get(route('areas.index'))->assertSee('id="projects"', false);
    }

    public function test_public_forms_show_a_busy_button_unless_they_manage_their_own(): void
    {
        $this->get(route('booking.track'))->assertOk()->assertSee('data-busy-forms', false);
        // These two forms already show their own progress while sending.
        $this->get(route('booking.create'))->assertOk()->assertSee('novalidate data-no-busy', false);
        $this->get(route('grievance.create'))->assertOk()->assertSee('novalidate data-no-busy', false);
    }

    public function test_pages_use_the_homepage_photo_as_their_header(): void
    {
        foreach (['destinations.index', 'areas.index', 'services', 'about', 'booking.track', 'booking.payment', 'grievance.create', 'contact',
                  'enquiry.create', 'booking.create', 'privacy', 'filming', 'credits'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('data-header-photo', false)
                ->assertSee('images/hero/danum-fog-1600.webp', false)
                ->assertSee('Christopher Michel') // the photo's licence requires a credit
                ->assertDontSee('&amp;amp;', false); // "&" shown as "&amp;"
        }

        $this->get(route('areas.index'))->assertSee('Conservation Areas &amp; Projects</h1>', false);
    }

    public function test_dark_page_tops_let_the_bar_start_transparent(): void
    {
        $this->get(route('about'))->assertOk()->assertSee('data-nav-over', false);
    }
}

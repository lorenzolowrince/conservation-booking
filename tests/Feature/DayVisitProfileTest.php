<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\User;
use App\Models\VisitorCategory;
use App\Support\DayVisitProfile;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Day Visit bookings: visitor profile and activity preferences. */
class DayVisitProfileTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $imbak;
    private ConservationArea $danum;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 09:00:00');
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->imbak = ConservationArea::where('code', 'ICCA')->firstOrFail();
        $this->danum = ConservationArea::where('code', 'DVCA')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dayVisit(array $overrides = []): array
    {
        $cat = fn ($code) => VisitorCategory::where('code', $code)->value('id');

        return array_merge([
            'conservation_area_id' => $this->imbak->id, 'booking_type' => 'day_trip', 'check_in_date' => '2026-07-10',
            'visitors' => [$cat('ADULT') => 2, $cat('CHILD_7_12') => 1],
            'contact_name' => 'Jane Tan', 'contact_email' => 'jane@example.com', 'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
        ], $overrides);
    }

    public function test_the_booking_form_asks_the_day_visit_questions(): void
    {
        $this->get(route('booking.create', ['area' => $this->imbak->slug, 'type' => 'day_trip']))->assertOk()
            ->assertSee('About your visit')->assertSee('Activity preferences')
            ->assertSee('Country of residence')->assertSee('<option value="MY"', false)->assertSee('Negeri Sembilan')
            ->assertDontSee('name="visit_profile[residency]"', false)
            ->assertSee('name="visit_profile[age_group]"', false)
            ->assertSee('Nature / rainforest experience')->assertSee('Interpretation')
            ->assertSee('Full day');
    }

    public function test_a_day_visit_stores_the_profile(): void
    {
        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile([
            'state_region' => ' Sabah ', 'preferred_contact' => 'whatsapp', 'visit_purpose' => 'birdwatching',
            'preferred_activity' => 'birding', 'residency' => 'international', 'special_interest' => 'birds', 'morning_activity' => 'yes',
            'night_activity' => 'no', 'private_guide' => 'yes', 'transfer' => 'no',
            'preferred_duration' => 'full_day', 'activity_flexibility' => 'flexible',
            'afternoon_activity' => '', 'unknown_field' => 'dropped',
        ]))->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame(2, $booking->num_adults);
        $this->assertSame(1, $booking->num_children);
        $this->assertSame('MY', $booking->visit_profile['country']);
        $this->assertSame('Sabah', $booking->visit_profile['state_region']);
        $this->assertSame('local', $booking->visit_profile['residency']); // worked out, not taken from input
        $this->assertSame('Malaysia', DayVisitProfile::display($booking->visit_profile, 'country'));
        $this->assertSame('full_day', $booking->visit_profile['preferred_duration']);
        $this->assertArrayNotHasKey('afternoon_activity', $booking->visit_profile);
        $this->assertArrayNotHasKey('unknown_field', $booking->visit_profile);
        $this->assertSame('Full day', DayVisitProfile::display($booking->visit_profile, 'preferred_duration'));
    }

    public function test_required_questions_must_be_answered(): void
    {
        $this->post(route('booking.store'), $this->dayVisit())->assertSessionHasErrors([
            'visit_profile.country', 'visit_profile.state_region', 'visit_profile.age_group', 'visit_profile.visitor_type',
            'visit_profile.heard_from', 'visit_profile.visit_purpose',
        ]);

        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile(['visit_purpose' => 'other']))
            ->assertSessionHasErrors(['visit_profile.purpose_other' => 'Please describe the purpose of your visit.']);

        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile(['state_region' => 'Narnia']))
            ->assertSessionHasErrors('visit_profile.state_region'); // Malaysia: one of the states

        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile(['country' => 'Malaysia']))
            ->assertSessionHasErrors('visit_profile.country'); // a country code from the list

        $this->assertSame(0, Booking::count());
    }

    public function test_answers_must_be_one_of_the_options(): void
    {
        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile([
            'age_group' => '99', 'preferred_duration' => '3h', 'night_activity' => 'maybe',
        ]))->assertSessionHasErrors([
            'visit_profile.age_group', 'visit_profile.preferred_duration', 'visit_profile.night_activity',
        ]);
    }

    public function test_residency_follows_country_and_state(): void
    {
        $this->assertSame('local', DayVisitProfile::residency('MY', 'Sabah'));
        $this->assertSame('domestic', DayVisitProfile::residency('MY', 'Selangor'));
        $this->assertSame('domestic', DayVisitProfile::residency('MY', 'Labuan'));
        $this->assertSame('international', DayVisitProfile::residency('SG', 'Central'));

        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile([
            'country' => 'GB', 'state_region' => 'Yorkshire', 'visit_purpose' => 'other', 'purpose_other' => 'School field trip',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $profile = Booking::sole()->visit_profile;
        $this->assertSame('international', $profile['residency']);
        $this->assertSame('School field trip', $profile['purpose_other']);
    }

    public function test_the_other_purpose_is_kept_only_for_other(): void
    {
        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile(['purpose_other' => 'Leftover text']))
            ->assertRedirect();

        $this->assertArrayNotHasKey('purpose_other', Booking::sole()->visit_profile);
    }

    public function test_other_booking_types_do_not_need_or_keep_a_profile(): void
    {
        $this->post(route('booking.store'), [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'customised', 'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-14', 'num_adults' => 4, 'num_children' => 0,
            'contact_name' => 'Jane Tan', 'contact_email' => 'jane@example.com', 'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
        ] + $this->dayVisitProfile(['age_group' => 'nonsense']))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull(Booking::sole()->visit_profile);
    }

    public function test_staff_see_the_profile_and_can_export_it(): void
    {
        $this->post(route('booking.store'), $this->dayVisit() + $this->dayVisitProfile(['transfer' => 'yes', 'heard_from' => 'social_media']));
        $booking = Booking::sole();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('Day Visit Profile')->assertSee('31–45')->assertSee('First-time')
            ->assertSee('Social media')->assertSee('Family experience')
            ->assertSee('Country of residence')->assertSee('Malaysia')->assertSee('Residency')->assertSee('Local')
            ->assertSee('Transfer requested')->assertSee('(2 adults, 1 child)');

        $csv = $this->actingAs($admin)->get(route('admin.bookings.export'))->assertOk()->streamedContent();
        [$header, $row] = array_map('str_getcsv', array_slice(explode("\n", trim(substr($csv, 3))), 0, 2));
        $this->assertContains('Age group', $header);
        $this->assertSame('31–45', $row[array_search('Age group', $header)]);
        $this->assertSame('Yes', $row[array_search('Transfer requested', $header)]);
        $this->assertSame('', $row[array_search('Night activity', $header)]);
    }

    public function test_the_profile_panel_is_hidden_for_other_bookings(): void
    {
        $booking = Booking::factory()->create(['conservation_area_id' => $this->danum->id]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('Day Visit Profile');
    }
}

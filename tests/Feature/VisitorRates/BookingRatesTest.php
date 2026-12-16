<?php

namespace Tests\Feature\VisitorRates;

use App\Models\AddOnItem;
use App\Models\Booking;
use App\Models\BookingPriceLine;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\PackagePrice;
use App\Models\RateRoomType;
use App\Models\User;
use App\Models\VisitorCategory;
use App\Services\Rates\BookingPricer;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Phase 4: bookings priced from the rate card (tests E3 and E4). */
class BookingRatesTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $danum;
    private ConservationArea $imbak;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 09:00:00'); // inside the 2026 card
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->danum = ConservationArea::where('code', 'DVCA')->firstOrFail();
        $this->imbak = ConservationArea::where('code', 'ICCA')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function room(string $code): RateRoomType
    {
        return RateRoomType::where('conservation_area_id', $this->danum->id)->where('code', $code)->firstOrFail();
    }

    private function addOn(string $code): AddOnItem
    {
        return AddOnItem::where('conservation_area_id', $this->danum->id)->where('code', $code)->firstOrFail();
    }

    private function category(string $code): int
    {
        return VisitorCategory::where('code', $code)->value('id');
    }

    private function danumPackage(array $overrides = []): array
    {
        return array_merge([
            'conservation_area_id' => $this->danum->id,
            'booking_type' => 'package',
            'package_id' => Package::where('conservation_area_id', $this->danum->id)->orderBy('id')->value('id'),
            'rate_room_type_id' => $this->room('SUPDLX')->id,
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12', // 3D2N
            'pax_single' => 0, 'pax_twin' => 2, 'pax_child' => 1, 'pax_infant' => 0,
            'contact_nationality' => 'Malaysian',
        ], $overrides);
    }

    private function contact(): array
    {
        return ['contact_name' => 'Jane Tan', 'contact_email' => 'jane@example.com', 'contact_phone' => '+60123456789'];
    }

    // ---------------------------------------------------------------- E3

    public function test_e3_package_quote_uses_package_prices_and_add_ons(): void
    {
        $data = $this->danumPackage(['addons' => [$this->addOn('NIGHT_WALK')->id => 3]]);

        // 2 x twin 1749.60 + 1 x kid 1090.80 + Night Walk 3 x 60 = 4770.00
        $this->getJson(route('booking.quote', $data))->assertOk()
            ->assertJson(['method' => 'rate_card', 'total' => 4770, 'tax_label' => 'SST & tourism tax (included)'])
            ->assertJsonPath('lines.0.unit_price', 1749.6)
            ->assertJsonPath('lines.1.unit_price', 1090.8)
            ->assertJsonPath('lines.2.amount', 180);

        // Non-Malaysian: INTL prices, tourism tax per room (twin 2958.40, kid 1738.80).
        $this->getJson(route('booking.quote', ['contact_nationality' => 'British'] + $data))->assertOk()
            ->assertJsonPath('lines.0.unit_price', 2958.4)
            ->assertJsonPath('lines.1.unit_price', 1738.8);
    }

    public function test_manual_override_is_the_price_charged(): void
    {
        PackagePrice::where(['rate_card_id' => 1, 'rate_room_type_id' => $this->room('SUPDLX')->id, 'stay_duration_id' => 1,
            'market' => 'LOCAL', 'occupancy' => 'TWIN'])->update(['manual_override_total' => 1500]);

        $this->getJson(route('booking.quote', $this->danumPackage(['pax_child' => 0])))->assertOk()
            ->assertJson(['total' => 3000]);
    }

    public function test_children_0_6_are_recorded_as_price_to_be_confirmed(): void
    {
        $this->post(route('booking.store'), $this->danumPackage(['pax_child' => 0, 'pax_infant' => 2]) + $this->contact())
            ->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertSame(2, $booking->num_adults);
        $this->assertSame(2, $booking->num_children);
        $this->assertEquals(3499.20, (float) $booking->total_amount);
        $this->assertSame(2, $booking->priceToConfirmCount());
        $this->assertNull($booking->priceLines->firstWhere('kind', BookingPriceLine::TO_CONFIRM)->unit_price);
    }

    public function test_package_rules_are_enforced(): void
    {
        $quote = fn (array $o) => $this->getJson(route('booking.quote', $this->danumPackage($o)));

        $quote(['pax_twin' => 3])->assertJsonValidationErrors('pax_twin');                                    // odd twin
        $quote(['rate_room_type_id' => $this->room('HOSTEL')->id])->assertJsonValidationErrors('pax_twin');  // no twin in hostel
        $quote(['pax_twin' => 0, 'pax_single' => 0])->assertJsonValidationErrors('num_adults');                // nobody 13+
        $quote(['check_out_date' => '2026-07-11'])->assertJsonValidationErrors('check_out_date');            // 1 night: no stay
        $quote(['addons' => [$this->addOn('NIGHT_WALK')->id => 2]])->assertJsonValidationErrors('addons.' . $this->addOn('NIGHT_WALK')->id); // min 3 pax
        $quote(['pax_twin' => 4, 'addons' => [$this->addOn('PRIV_4WD')->id => 1]])->assertJsonValidationErrors('addons.' . $this->addOn('PRIV_4WD')->id); // 5 guests > 4
        $quote(['addons' => [$this->addOn('PRIV_4WD')->id => 3]])->assertJsonValidationErrors('addons.' . $this->addOn('PRIV_4WD')->id);  // max 2 ways
        $quote(['addons' => [$this->addOn('PRIV_4WD')->id => 2]])->assertOk()->assertJsonPath('lines.2.amount', 900); // return, local
    }

    public function test_add_on_min_days(): void
    {
        $guide = $this->addOn('PRIVATE_GUIDE');
        $guide->update(['min_days' => 4]);

        $this->getJson(route('booking.quote', $this->danumPackage(['addons' => [$guide->id => 1]])))
            ->assertJsonValidationErrors('addons.' . $guide->id);
        $this->getJson(route('booking.quote', $this->danumPackage(['check_out_date' => '2026-07-13', 'addons' => [$guide->id => 1]])))
            ->assertOk();
    }

    public function test_visit_date_outside_every_active_card_keeps_existing_package_price(): void
    {
        $package = Package::findOrFail($this->danumPackage()['package_id']);

        $this->getJson(route('booking.quote', $this->danumPackage(['check_in_date' => '2027-03-01', 'check_out_date' => '2027-03-03'])))
            ->assertOk()
            ->assertJson(['method' => 'legacy', 'subtotal' => round($package->price_per_person * 2, 2), 'tax_label' => 'SST (6%)']);
    }

    // ---------------------------------------------------------------- E4

    public function test_e4_booking_keeps_its_prices_after_rates_change(): void
    {
        $data = $this->danumPackage(['addons' => [$this->addOn('NIGHT_WALK')->id => 3]]) + $this->contact();
        $this->post(route('booking.store'), $data)->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertEquals(4770.00, (float) $booking->total_amount);
        $this->assertEquals(340.00, (float) $booking->tax);  // SST inside the package prices
        $this->assertEquals(4430.00, (float) $booking->subtotal);
        $this->assertCount(3, $booking->priceLines);
        $this->assertEquals(1749.60, (float) $booking->priceLines[0]->unit_price);
        $this->assertSame(1, $booking->priceLines[0]->rate_card_id);

        // Rates change afterwards: prices regenerated higher, add-on dearer.
        PackagePrice::query()->update(['final_total' => 9999, 'manual_override_total' => 8888]);
        $this->addOn('NIGHT_WALK')->update(['malaysian_rate' => 500]);

        $booking->refresh();
        $this->assertEquals(4770.00, (float) $booking->total_amount);
        $this->assertEquals(1749.60, (float) $booking->priceLines[0]->unit_price);
        $this->assertEquals(180.00, (float) $booking->priceLines[2]->amount);

        // ...while a new quote uses the new rates.
        $this->getJson(route('booking.quote', $data))->assertJsonPath('lines.0.unit_price', 8888);

        $this->get(route('booking.confirmation', $booking->booking_ref))->assertOk()
            ->assertSee('Adult, twin sharing')->assertSee('RM 4,770.00')->assertSee('SST &amp; tourism tax (included)', false);
    }

    // ---------------------------------------------------------------- Day visit

    public function test_day_visit_is_priced_by_age_group_and_residency(): void
    {
        $data = [
            'conservation_area_id' => $this->imbak->id, 'booking_type' => 'day_trip', 'check_in_date' => '2026-07-10',
            'visitors' => [$this->category('ADULT') => 2, $this->category('SENIOR') => 1, $this->category('CHILD_0_6') => 1, $this->category('OKU') => 1],
            'contact_nationality' => 'Malaysian',
        ];

        // ICCA local: adult 10; others per the 2026 card; 0-6 free.
        $local = $this->getJson(route('booking.quote', $data))->assertOk()->assertJson(['method' => 'rate_card', 'tax' => 0, 'tax_label' => null])->json();
        $foreign = $this->getJson(route('booking.quote', ['contact_nationality' => 'British'] + $data))->assertOk()->json();
        $this->assertGreaterThan($local['total'], $foreign['total']);
        $this->assertStringContainsString('(free)', collect($local['lines'])->pluck('description')->implode(' '));

        $this->post(route('booking.store'), $data + $this->contact() + $this->dayVisitProfile())->assertRedirect();
        $booking = Booking::latest('id')->first();
        $this->assertSame('2026-07-10', $booking->check_out_date->toDateString()); // same-day visit
        $this->assertSame(4, $booking->num_adults);   // adult, senior, OKU
        $this->assertSame(1, $booking->num_children);
        $this->assertEquals($local['total'], (float) $booking->total_amount);
        $this->assertCount(4, $booking->priceLines);
    }

    public function test_day_visit_needs_a_grown_up(): void
    {
        $this->getJson(route('booking.quote', [
            'conservation_area_id' => $this->imbak->id, 'booking_type' => 'day_trip', 'check_in_date' => '2026-07-10',
            'visitors' => [$this->category('CHILD_7_12') => 2], 'contact_nationality' => 'Malaysian',
        ]))->assertJsonValidationErrors('num_adults');
    }

    // ---------------------------------------------------------------- Booking types

    public function test_only_booking_types_the_area_offers_are_accepted(): void
    {
        $this->assertSame(['package', 'customised'],
            BookingPricer::offeredTypes($this->danum->load('bookingTypes', 'accommodationTypes')));

        // "Accommodation only" is switched off: rooms are booked as part of a package.
        $this->post(route('booking.store'), [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'accommodation_only',
            'check_in_date' => '2026-07-10', 'check_out_date' => '2026-07-12', 'num_adults' => 2, 'num_children' => 0,
            'contact_nationality' => 'Malaysian',
        ] + $this->contact())->assertSessionHasErrors('booking_type');
        config(['booking.accommodation_only' => true]);
        $this->assertSame(['package', 'accommodation_only', 'customised'],
            BookingPricer::offeredTypes($this->danum->fresh()->load('bookingTypes', 'accommodationTypes')));

        $this->post(route('booking.store'), [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'day_trip',
            'check_in_date' => '2026-07-10', 'num_adults' => 2, 'num_children' => 0, 'contact_nationality' => 'Malaysian',
        ] + $this->contact() + $this->dayVisitProfile())->assertSessionHasErrors('booking_type');
    }

    public function test_customised_tour_is_a_quotation_request(): void
    {
        $this->getJson(route('booking.quote', [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'customised', 'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-14', 'num_adults' => 12, 'contact_nationality' => 'Malaysian',
        ]))->assertOk()->assertJson(['method' => 'quote_request', 'total' => 0]);

        $this->post(route('booking.store'), [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'customised', 'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-14', 'num_adults' => 12, 'num_children' => 0, 'contact_nationality' => 'Malaysian',
        ] + $this->contact())->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertSame('customised', $booking->booking_type);
        $this->assertEquals(0, (float) $booking->total_amount);
        $this->get(route('booking.confirmation', $booking->booking_ref))->assertSee('sends a quotation');
    }

    public function test_wizard_shows_room_types_and_booking_types(): void
    {
        $this->get(route('booking.create'))->assertOk()
            ->assertSee('name="rate_room_type_id" value="' . $this->room('SUPDLX')->id . '"', false)
            ->assertSee('Customised tour')
            ->assertSee('Night Walk');
    }

    public function test_homepage_offers_each_area_its_own_booking_types(): void
    {
        $choices = $this->get(route('home'))->assertOk()
            ->assertSee('Begin Your Borneo Journey')
            ->assertSee('How would you like to visit?')
            ->assertSee('name="area" value="' . $this->danum->slug . '"', false)
            ->assertDontSee('Check availability')
            ->viewData('bookingChoices');

        $danum = $choices->firstWhere('slug', $this->danum->slug);
        $this->assertSame(['package', 'customised'], $danum['types']);
        $this->assertSame($this->danum->location, $danum['location']);
        // The browser gets only what the picker needs, not the area model.
        $this->get(route('home'))->assertDontSee('"area":{', false);
    }

    public function test_a_booking_type_from_the_homepage_skips_the_steps_it_answers(): void
    {
        $startStep = function (array $query) {
            preg_match('/bookingWizard\(.*?\), (\d), /s', $this->get(route('booking.create', $query))->assertOk()->getContent(), $m);

            return (int) $m[1];
        };

        $this->assertSame(3, $startStep(['area' => $this->danum->slug, 'type' => 'customised']));
        $this->assertSame(2, $startStep(['area' => $this->danum->slug, 'type' => 'package']));   // a package still has to be chosen
        $this->assertSame(2, $startStep(['area' => $this->danum->slug, 'type' => 'day_trip']));  // not offered at Danum
        $this->assertSame(2, $startStep(['area' => $this->danum->slug]));
        $this->assertSame(1, $startStep([]));
    }

    // ---------------------------------------------------------------- Admin

    public function test_admin_creates_a_rate_card_package_booking(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.bookings.create'))->assertOk()->assertSee('Room type (rate card)');

        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->danumPackage(['pax_twin' => 0, 'pax_single' => 1, 'pax_child' => 0]) + $this->contact())
            ->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertEquals(2073.60, (float) $booking->total_amount); // SUPDLX 3D2N single, local
        $this->assertSame(1, $booking->num_adults);

        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Adult, single room');
    }
}

<?php

namespace Tests\Feature\VisitorRates;

use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\CustomisedItem;
use App\Models\CustomisedItemRate;
use App\Models\CustomisedVisitorType;
use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\User;
use App\Models\VisitorCategory;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Customised tours built and priced on the booking form (docs/customised-tours.md). */
class CustomisedTourTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $danum;

    private RateCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 09:00:00');
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->danum = ConservationArea::where('code', 'DVCA')->firstOrFail();
        $this->card = RateCard::sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, ?string $unit = null): int
    {
        return CustomisedItem::where('rate_card_id', $this->card->id)->where('conservation_area_id', $this->danum->id)
            ->where('name', $name)->when($unit, fn ($q) => $q->where('unit', $unit))->value('id');
    }

    private function category(string $code): int
    {
        return VisitorCategory::where('code', $code)->value('id');
    }

    private function type(string $code): int
    {
        return CustomisedVisitorType::where('code', $code)->value('id');
    }

    private function rate(string $name, string $category): string
    {
        return CustomisedItemRate::where('customised_item_id', $this->item($name))->where('visitor_category_id', $this->category($category))->value('rate');
    }

    /** 8 university students (CAT C), 2 nights in 4 Deluxe rooms. */
    private function tour(array $tour = [], array $booking = []): array
    {
        return $booking + [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'customised',
            'check_in_date' => '2026-07-10', 'check_out_date' => '2026-07-12', 'num_adults' => 7, 'num_children' => 1,
            'contact_name' => 'Dr Lim', 'contact_email' => 'lim@example.com', 'contact_phone' => '+60123456789', 'contact_nationality' => 'Malaysian',
            'tour' => array_replace([
                'group_name' => 'UMS Biology Year 2',
                'visitor_type_id' => $this->type('GOVERNMENT'),
                'visitor_category_id' => $this->category('CAT_C'),
                'accommodation_item_id' => $this->item('Deluxe'),
                'units' => 4,
                'meals' => [0 => ['L', 'D'], 1 => ['B', 'L', 'D'], 2 => ['B']],
                'guide_item_id' => $this->item('Ranger'),
                'items' => [$this->item('Night Walk') => 1],
            ], $tour),
        ];
    }

    public function test_the_sheet_rates_and_item_settings_are_set_up(): void
    {
        // CAT F from the sheet, and merged cells spread across their categories.
        $this->assertSame('475.00', $this->rate('Tambun Chalet', 'CAT_F'));
        $this->assertSame('105.00', $this->rate('Hostel', 'CAT_F'));
        $this->assertSame('30.00', $this->rate('User Charges (Hostel & Tented Camp)', 'CAT_F'));
        $this->assertSame(['60.00', '60.00', '120.00', '120.00'], [$this->rate('Ranger', 'CAT_B'), $this->rate('Ranger', 'CAT_C'), $this->rate('Ranger', 'CAT_E'), $this->rate('Ranger', 'CAT_F')]);
        $this->assertSame('380.00', $this->rate('Mini Theater', 'CAT_F'));

        $get = fn ($name, $unit = null) => CustomisedItem::find($this->item($name, $unit));
        $this->assertSame(['ACCOMMODATION', 'PER_UNIT_NIGHT', 'STANDARD'], [$get('Deluxe')->category, $get('Deluxe')->charge_basis, $get('Deluxe')->cost_type]);
        $this->assertSame(['PER_PERSON_NIGHT', true], [$get('Hostel')->charge_basis, $get('Hostel')->basic_lodging]);
        $this->assertSame(['COMPULSORY', 'PER_PERSON'], [$get('Conservation Fee')->cost_type, $get('Conservation Fee')->charge_basis]);
        $this->assertSame(['DIRECT_COST', 'FULL'], [$get('Whole Day Full Meals (B, L, D)')->cost_type, $get('Whole Day Full Meals (B, L, D)')->meal_code]);
        $this->assertSame(['GUIDE', 'PER_GUIDE_DAY'], [$get('Ranger')->category, $get('Ranger')->charge_basis]);
        $this->assertSame($this->type('RESEARCHER'), $get('Tambun Chalet (Visitor Type 1)', 'room-night')->customised_visitor_type_id);
        $this->assertFalse($get('Tambun Chalet (Visitor Type 1)', 'room-month')->is_public);
        $this->assertSame(4, CustomisedVisitorType::count());
    }

    public function test_a_tour_built_online_is_priced_and_gets_a_quotation(): void
    {
        $this->post(route('booking.store'), $this->tour())->assertRedirect();

        $booking = Booking::with('priceLines')->latest('id')->firstOrFail();
        // Deluxe 4 x 2 x 180 = 1440; conservation 8 x 30 = 240; no bench fee (researchers only); user charges 24 x 50 = 1200;
        // full meals 8 x 125 = 1000; breakfast 8 x 35 = 280; lunch 8 x 40 = 320; dinner 8 x 50 = 400;
        // ranger 2 guides x 3 days x 60 = 360; night walk 60. Items 5300.00, admin 5% 265.00, SST 8% 445.20.
        $this->assertSame('6010.20', $booking->total_amount);
        $this->assertSame('445.20', $booking->tax);
        $this->assertSame('5565.00', $booking->subtotal);
        $this->assertFalse($booking->priceLines->contains(fn ($l) => str_starts_with($l->description, 'Bench Fee')));
        $this->assertSame(['UMS Biology Year 2', 'Cat C: University / Adults 18+', 2, 'Ranger'],
            [$booking->tour_config['group_name'], $booking->tour_config['visitor_category'], $booking->tour_config['guides'], $booking->tour_config['guide']]);
        $this->assertSame([0 => ['L', 'D'], 1 => ['FULL'], 2 => ['B']], $booking->tour_config['meals']);
        $this->assertTrue($booking->priceLines->contains('description', 'Whole Day Full Meals (B, L, D) (8 guests × 1 day)'));
        $this->assertTrue($booking->priceLines->contains('description', 'Admin charge (5%)'));

        $quotation = Quotation::with('lines')->sole();
        $this->assertSame($booking->id, $quotation->booking_id);
        $this->assertSame(['QT-2026-0001', 'UMS Biology Year 2', '6010.20', '5300.00', 2], [$quotation->quotation_no, $quotation->client_name, $quotation->total, $quotation->subtotal, $quotation->guides]);
        $this->assertSame('Government / Organization / NGOs', $quotation->visitor_type);
        $this->assertCount(9, $quotation->lines);

        $this->get(route('booking.confirmation', $booking->booking_ref))->assertOk()->assertSee('6,010.20')->assertSee('SST');
    }

    public function test_item_settings_list_every_item_of_the_area(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'all_areas' => true]);
        $html = $this->actingAs($admin)->get(route('admin.rates.customised.index', ['card' => $this->card->id, 'area' => $this->danum->id]))->assertOk()->getContent();

        $count = CustomisedItem::where('rate_card_id', $this->card->id)->where('conservation_area_id', $this->danum->id)->count();
        $this->assertSame($count, substr_count($html, 'only for visitor type"'));
        $this->assertStringContainsString('aria-label="Bench Fee only for visitor type"', $html);
    }

    public function test_only_researchers_pay_the_bench_fee(): void
    {
        $this->assertSame($this->type('RESEARCHER'), CustomisedItem::find($this->item('Bench Fee'))->customised_visitor_type_id);

        $this->post(route('booking.store'), $this->tour(['visitor_type_id' => $this->type('RESEARCHER')]))->assertRedirect();

        $booking = Booking::with('priceLines')->latest('id')->firstOrFail();
        // 8 guests x 2 nights x RM 7.
        $this->assertTrue($booking->priceLines->contains('description', 'Bench Fee (8 guests × 2 nights)'));
        $this->assertSame('112.00', $booking->priceLines->firstWhere('description', 'Bench Fee (8 guests × 2 nights)')->amount);
    }

    public function test_the_estimate_needs_no_nationality_and_foreign_groups_pay_tourism_tax(): void
    {
        $data = $this->tour(['visitor_category_id' => $this->category('CAT_F')]);
        unset($data['contact_nationality'], $data['contact_name'], $data['contact_email'], $data['contact_phone']);

        $quote = $this->getJson(route('booking.quote', $data))->assertOk()->json();
        $this->assertSame('rate_card', $quote['method']);
        $this->assertSame('SST (8%) & tourism tax', $quote['tax_label']);
        $this->assertGreaterThan(0, $quote['total']);
    }

    public function test_rules_of_the_sheet_are_enforced(): void
    {
        // Own food only in the hostel or tented camp.
        $this->post(route('booking.store'), $this->tour(['meals' => [0 => ['OWN']]]))->assertSessionHasErrors('tour.meals.0');

        // The Visitor Type 1 chalet rate is for researchers only.
        $vt1 = $this->item('Tambun Chalet (Visitor Type 1)', 'room-night');
        $this->post(route('booking.store'), $this->tour(['accommodation_item_id' => $vt1]))->assertSessionHasErrors('tour.accommodation_item_id');
        // Accommodation needs a night; a guide type is needed; a visitor category is needed.
        $this->post(route('booking.store'), $this->tour([], ['check_out_date' => '2026-07-10']))->assertSessionHasErrors('tour.accommodation_item_id');
        $this->post(route('booking.store'), $this->tour(['guide_item_id' => '']))->assertSessionHasErrors('tour.guide_item_id');
        $this->post(route('booking.store'), $this->tour(['visitor_category_id' => '']))->assertSessionHasErrors('tour.visitor_category_id');
        // An item from the automatic charges can't be chosen as a quantity.
        $this->post(route('booking.store'), $this->tour(['items' => [$this->item('Conservation Fee') => 3]]))->assertSessionHasErrors();

        // Own food is fine in the hostel.
        $this->post(route('booking.store'), $this->tour(['accommodation_item_id' => $this->item('Hostel'), 'meals' => [0 => ['OWN']]]))->assertSessionDoesntHaveErrors();
    }

    public function test_a_one_day_tour_and_large_groups(): void
    {
        $this->post(route('booking.store'), $this->tour(
            ['accommodation_item_id' => '', 'meals' => [0 => ['L', 'TEA']]],
            ['check_out_date' => '2026-07-10', 'num_adults' => 45, 'num_children' => 0],
        ))->assertSessionDoesntHaveErrors()->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertSame(8, $booking->tour_config['guides']); // 45 guests: 8 guides
        $this->assertFalse($booking->priceLines->contains(fn ($l) => str_starts_with($l->description, 'Bench Fee'))); // no night
    }

    public function test_an_area_without_items_still_asks_for_a_quotation(): void
    {
        $imbak = ConservationArea::where('code', 'ICCA')->firstOrFail();
        $this->getJson(route('booking.quote', $this->tour([], ['conservation_area_id' => $imbak->id])))
            ->assertOk()->assertJson(['method' => 'quote_request', 'total' => 0]);
    }

    public function test_staff_changes_to_the_quotation_reach_the_unpaid_booking(): void
    {
        $this->post(route('booking.store'), $this->tour())->assertRedirect();
        $booking = Booking::latest('id')->first();
        $quotation = Quotation::with('lines')->sole();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);

        $payload = [
            'card' => $this->card->id, 'area' => $this->danum->id, 'client_name' => $quotation->client_name,
            'arrival_date' => '2026-07-10', 'departure_date' => '2026-07-12', 'visitor_category_id' => $quotation->visitor_category_id,
            'adults' => 7, 'children' => 1, 'booking_ref' => $booking->booking_ref,
            'lines' => $quotation->lines->map(fn ($l) => ['customised_item_id' => $l->customised_item_id, 'qty' => $l->qty])->all(),
        ];

        // Compulsory fees and direct costs can't be discounted: only the 2640.00 of rooms and user charges can.
        $this->actingAs($admin)->put(route('admin.rates.quotations.update', $quotation), $payload + ['discount_amount' => 2700, 'discount_reference' => 'YS/1'])
            ->assertSessionHasErrors('discount_amount');

        $this->put(route('admin.rates.quotations.update', $quotation), $payload + ['discount_amount' => 300, 'discount_reference' => 'YS/2026/7'])
            ->assertSessionHasNoErrors();
        // 5300 - 300 = 5000; admin 250; SST 8% of 5250 = 420; total 5670.
        $this->assertSame('5670.00', $booking->fresh()->total_amount);
        $this->assertTrue($booking->fresh()->priceLines->contains('description', 'Discount (YS/2026/7)'));

        // Once paid, the booking keeps its price.
        $booking->update(['payment_status' => 'paid']);
        $this->put(route('admin.rates.quotations.update', $quotation), $payload)->assertSessionHasNoErrors();
        $this->assertSame('5670.00', $booking->fresh()->total_amount);
    }

    public function test_admin_sets_up_items_visitor_types_and_other_areas(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'all_areas' => true]);
        $this->actingAs($admin)->get(route('admin.rates.customised.index', ['area' => $this->danum->id]))
            ->assertOk()->assertSee('Item settings')->assertSee('Sabah Nature Club');

        $walk = $this->item('Night Walk');
        $this->put(route('admin.rates.customised.settings'), [
            'card' => $this->card->id, 'confirm_active' => 1,
            'settings' => [$walk => ['category' => 'ACTIVITY', 'charge_basis' => 'QUANTITY', 'cost_type' => 'STANDARD', 'is_public' => 0]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['STANDARD', false], [CustomisedItem::find($walk)->cost_type, CustomisedItem::find($walk)->is_public]);

        $this->post(route('admin.rates.customised.visitor-types.store'), ['name' => 'Media / Filming crew'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customised_visitor_types', ['name' => 'Media / Filming crew', 'code' => 'MEDIA_FILMING_CREW']);

        $maliau = ConservationArea::where('code', 'MBCA')->firstOrFail();
        $this->post(route('admin.rates.customised.copy'), ['card' => $this->card->id, 'confirm_active' => 1, 'area' => $maliau->id, 'from_area' => $this->danum->id])
            ->assertRedirect();
        $this->assertSame(43, CustomisedItem::where('conservation_area_id', $maliau->id)->count());
        $this->assertSame('475.00', CustomisedItemRate::whereHas('item', fn ($q) => $q->where('conservation_area_id', $maliau->id)->where('name', 'Tambun Chalet'))
            ->where('visitor_category_id', $this->category('CAT_F'))->value('rate'));
        // Copying again is refused: the area already has items.
        $this->post(route('admin.rates.customised.copy'), ['card' => $this->card->id, 'confirm_active' => 1, 'area' => $maliau->id, 'from_area' => $this->danum->id])
            ->assertSessionHas('error');
    }

    public function test_cloning_a_card_keeps_item_settings(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);
        $this->actingAs($admin)->post(route('admin.rates.cards.clone', $this->card), [
            'name' => 'Visitor Rates 2027', 'year' => 2027, 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'increase_pct' => 5,
        ])->assertRedirect();
        $draft = RateCard::where('name', 'Visitor Rates 2027')->sole();
        $hostel = CustomisedItem::where('rate_card_id', $draft->id)->where('name', 'Hostel')->sole();

        $this->assertSame(['PER_PERSON_NIGHT', true], [$hostel->charge_basis, $hostel->basic_lodging]);
        $this->assertSame('110.25', $hostel->rates()->where('visitor_category_id', $this->category('CAT_F'))->value('rate'));
    }
}

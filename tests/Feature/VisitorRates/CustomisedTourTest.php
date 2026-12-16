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
use App\Services\GuestDocuments;
use App\Support\CustomisedTour;
use App\Support\GuestId;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        Storage::fake('local');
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

    /** A copy of a MyKad / passport uploaded from this browser (GuestDocuments). */
    private function document(): string
    {
        $token = Str::random(40).'.jpg';
        Storage::disk('local')->put(GuestDocuments::PENDING.'/'.$token, "\xFF\xD8\xFF fake jpeg");
        $this->withSession(['guest_document_tokens' => [...session()->get('guest_document_tokens', []), $token]]);

        return $token;
    }

    /** A local guest with a MyKad (born $born, YYMMDD), with an uploaded copy. */
    private function local(string $born, string $type = 'GOVERNMENT', int $serial = 0, string $gender = 'M'): array
    {
        static $n = 0;
        $last = $gender === 'M' ? 1 : 2;

        return ['name' => 'Guest '.(++$n), 'origin' => 'LOCAL', 'id_no' => $born.'-12-'.str_pad((string) ($serial ?: $n), 3, '0', STR_PAD_LEFT).$last,
            'type' => $this->type($type), 'document' => $this->document()];
    }

    /** An international guest with a passport, with an uploaded copy. */
    private function foreigner(string $dob, string $type = 'RESEARCHER', string $gender = 'F', string $nationality = 'Singapore'): array
    {
        return ['name' => 'Visitor '.Str::random(4), 'origin' => 'INTL', 'id_no' => 'K'.random_int(1000000, 9999999).'X', 'nationality' => $nationality,
            'dob' => $dob, 'gender' => $gender, 'type' => $this->type($type), 'document' => $this->document()];
    }

    /** 8 local university students and staff (CAT C), 2 nights in 4 Deluxe rooms. */
    private function tour(array $tour = [], array $booking = [], ?array $guests = null, string $type = 'GOVERNMENT'): array
    {
        $guests ??= array_map(fn ($i) => $this->local('0'.$i.'0315', $type, $i + 100), range(1, 8));

        return $booking + [
            'conservation_area_id' => $this->danum->id, 'booking_type' => 'customised',
            'check_in_date' => '2026-07-10', 'check_out_date' => '2026-07-12',
            'contact_name' => 'Dr Lim', 'contact_email' => 'lim@example.com', 'contact_phone' => '+60123456789', 'contact_nationality' => 'Malaysian',
            'tour' => array_replace([
                'group_name' => 'UMS Biology Year 2',
                'guests' => $guests,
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
        // ranger 2 guides x 3 days x 60 = 360. Items 5240.00, admin 5% 262.00, SST 8% 440.16.
        // The night walk is an optional activity: recorded for planning, paid at the destination.
        $this->assertSame('5942.16', $booking->total_amount);
        $this->assertSame('440.16', $booking->tax);
        $this->assertSame('5502.00', $booking->subtotal);
        $this->assertFalse($booking->priceLines->contains(fn ($l) => str_starts_with($l->description, 'Night Walk')));
        $this->assertSame(['Night Walk' => 1], $booking->tour_config['activities']);
        $this->assertFalse($booking->priceLines->contains(fn ($l) => str_starts_with($l->description, 'Bench Fee')));
        $this->assertSame(['UMS Biology Year 2', 'Cat C: University / Adults 18+', 2, 'Ranger'],
            [$booking->tour_config['group_name'], $booking->tour_config['visitor_category'], $booking->tour_config['guides'], $booking->tour_config['guide']]);
        $this->assertSame([0 => ['L', 'D'], 1 => ['FULL'], 2 => ['B']], $booking->tour_config['meals']);
        $this->assertTrue($booking->priceLines->contains('description', 'Whole Day Full Meals (B, L, D) (Cat C: 8 guests × 1 day)'));
        $this->assertSame([8, 0], [$booking->num_adults, $booking->num_children]);

        // The guest list, with the MyKad stored encrypted and the copies moved to the booking's folder.
        $this->assertCount(8, $booking->guests);
        $first = $booking->guests->first();
        $this->assertSame(['010315-12-1011', '2001-03-15', 'M', 25, 'adult'], [$first->ic_passport, $first->date_of_birth->toDateString(), $first->gender, $first->age, $first->type]);
        $this->assertStringNotContainsString('010315', (string) DB::table('booking_guests')->where('id', $first->id)->value('ic_passport'));
        Storage::disk('local')->assertExists(GuestDocuments::DIR.'/'.$first->document_file);
        $this->assertSame([], Storage::disk('local')->files(GuestDocuments::PENDING));
        $this->assertTrue($booking->priceLines->contains('description', 'Admin charge (5%)'));

        $quotation = Quotation::with('lines')->sole();
        $this->assertSame($booking->id, $quotation->booking_id);
        $this->assertSame(['QT-2026-0001', 'UMS Biology Year 2', '5942.16', '5240.00', 2], [$quotation->quotation_no, $quotation->client_name, $quotation->total, $quotation->subtotal, $quotation->guides]);
        $this->assertSame('Government / Organization / NGOs', $quotation->visitor_type);
        $this->assertCount(8, $quotation->lines);

        // The guest sees the tour price, SST and total, never the item lines (admin team only).
        $this->get(route('booking.confirmation', $booking->booking_ref))->assertOk()->assertSee('5,942.16')->assertSee('SST (8%)')
            ->assertSee('Tour price')->assertSee('5,502.00')->assertDontSee('Conservation Fee')->assertDontSee('Deluxe (4 rooms');
        $mail = (new \App\Mail\BookingGuestMail($booking->fresh(), 'received'))->render();
        $this->assertStringContainsString('Tour price', $mail);
        $this->assertStringNotContainsString('Conservation Fee', $mail);
        // Staff still see every line.
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'all_areas' => true]);
        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Conservation Fee');
    }

    public function test_the_public_never_receives_item_rates(): void
    {
        $data = $this->tour([], [], [$this->local('900101'), $this->foreigner('1990-05-01')]);
        $quote = $this->postJson(route('booking.quote'), $data)->assertOk()->json();
        $this->assertSame([], $quote['lines']);
        $this->assertSame(['Tour price', 'SST (8%)', 'Tourism tax (international guests)'], array_column($quote['rows'], 'label'));
        $this->assertEqualsWithDelta($quote['total'], array_sum(array_column($quote['rows'], 'amount')), 0.001);

        // The booking form knows which categories an item is offered to, not its rate.
        $card = collect(app(\App\Services\Rates\BookingRateOptions::class)->forWizard()['cards'])->firstWhere('id', $this->card->id);
        $deluxe = collect($card['customised'][$this->danum->id])->firstWhere('name', 'Deluxe');
        $this->assertArrayNotHasKey('rates', $deluxe);
        $this->assertContains($this->category('CAT_F'), $deluxe['cats']->all());
        // Compulsory charges carry what they are for, instead of a rate.
        $fee = collect($card['customised'][$this->danum->id])->firstWhere('name', 'Conservation Fee');
        $this->assertSame(CustomisedTour::chargeNote('Conservation Fee'), $fee['note']);
        $this->assertArrayNotHasKey('rates', $fee);
        $this->assertNull($deluxe['note']);
        $this->get(route('booking.create', ['area' => $this->danum->slug, 'type' => 'customised']))->assertOk();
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

        $this->post(route('booking.store'), $this->tour([], [], null, 'RESEARCHER'))->assertRedirect();

        $booking = Booking::with('priceLines')->latest('id')->firstOrFail();
        // 8 guests x 2 nights x RM 7.
        $this->assertSame('112.00', $booking->priceLines->firstWhere('description', 'Bench Fee (Cat C: 8 guests × 2 nights)')?->amount);
    }

    public function test_each_guest_chooses_their_own_accommodation(): void
    {
        $guests = array_map(fn ($i) => $this->local('0'.$i.'0315', 'GOVERNMENT', $i + 200), range(1, 6));
        foreach ([0, 1, 2, 3] as $i) {
            $guests[$i]['stay'] = (string) $this->item('Deluxe');
        }
        $guests[4]['stay'] = (string) $this->item('Hostel');
        $guests[5]['stay'] = ''; // day visit
        $tour = ['accommodation_item_id' => null, 'units' => [$this->item('Deluxe') => 2]];

        $this->post(route('booking.store'), $this->tour($tour, [], $guests))->assertSessionHasNoErrors()->assertRedirect();
        $booking = Booking::with('priceLines', 'guests')->latest('id')->firstOrFail();
        $line = fn (string $text) => $booking->priceLines->first(fn ($l) => str_contains($l->description, $text));

        // Deluxe by the room for the four sharing it; the hostel per guest, per night.
        $this->assertSame('Deluxe (2 rooms × 2 nights)', $line('Deluxe')->description);
        $this->assertEquals(4, $line('Deluxe')->qty);
        $this->assertSame('Hostel (Cat C: 1 guest × 2 nights)', $line('Hostel (')->description);
        // User charges: the hostel rate for the hostel guest, the other rate for everyone else.
        $this->assertSame('User Charges (Hostel & Tented Camp) (Cat C: 1 guest × 3 days)', $line('User Charges (Hostel')->description);
        $this->assertSame('User Charges (Cat C: 5 guests × 3 days)', $line('User Charges (Cat C')->description);
        $this->assertSame('Deluxe (4 guests, 2 rooms); Hostel (1 guest)', $booking->tour_config['accommodation']);
        $this->assertSame(['Deluxe', 'Deluxe', 'Deluxe', 'Deluxe', 'Hostel', null], $booking->guests->pluck('accommodation')->all());

        $quote = fn (array $t, array $g) => $this->getJson(route('booking.quote', $this->tour($t, [], $g)));
        // Own food only when everyone staying is in the hostel or tented camp.
        $quote(['meals' => [0 => ['OWN']]] + $tour, $guests)->assertJsonValidationErrors('tour.meals.0');
        // A room type needs its number of rooms.
        $quote(['units' => []] + $tour, $guests)->assertJsonValidationErrors('tour.units.'.$this->item('Deluxe'));
        // A guest can only choose what is offered to them.
        $guests[5]['stay'] = (string) $this->item('Tambun Chalet (Visitor Type 1)', 'room-night');
        $quote($tour, $guests)->assertJsonValidationErrors('tour.guests.5.stay');
    }

    public function test_guests_say_how_many_dslr_cameras_they_bring(): void
    {
        $camera = $this->item(\App\Support\CustomisedTour::DSLR_CAMERA_FEE);
        $this->assertNotNull($camera);
        $this->assertSame(0, CustomisedItem::find($camera)->rates()->where('rate', '>', 0)->count());

        $this->get(route('booking.create'))->assertOk()
            ->assertSee('Number of DSLR cameras')->assertSee('Please indicate whether you will be bringing any DSLR cameras.')
            ->assertSee('weather-dependent and subject to availability');

        $this->post(route('booking.store'), $this->tour(['items' => [$camera => 2]]))->assertSessionHasNoErrors();
        // Recorded on the quotation with the count, at no charge until the DSLR rate is set.
        $line = Quotation::with('lines')->sole()->lines->firstWhere('customised_item_id', $camera);
        $this->assertSame(['2.00', '0.00'], [$line->qty, $line->amount]);
    }

    public function test_international_guests_choose_their_rooms_for_tourism_tax(): void
    {
        $guests = [$this->foreigner('1980-07-07', 'RESEARCHER', 'F'), $this->foreigner('1979-08-08', 'RESEARCHER', 'M', 'Japan')];
        $quote = fn (array $tour) => $this->getJson(route('booking.quote', $this->tour($tour, [], $guests)));
        $tax = Money::cents($this->card->ttx_per_night_intl) * 2; // per room, 2 nights

        // Blank is two to a room (one room); a second room adds one room's tax.
        $one = $quote([])->assertOk()->json('tax');
        $two = $quote(['rooms' => 2])->assertOk()->json('tax');
        $this->assertSame($tax, (int) round(($two - $one) * 100));
        $this->assertSame($one, $quote(['rooms' => 1])->json('tax'));
        $quote(['rooms' => 3])->assertJsonValidationErrors('tour.rooms');
        // The booking's quotation records the rooms.
        $this->post(route('booking.store'), $this->tour(['rooms' => 2], [], $guests))->assertSessionHasNoErrors();
        $this->assertSame([2, Money::format($tax * 2)], [Quotation::sole()->ttx_rooms, Quotation::sole()->ttx_amount]);
    }

    public function test_a_mixed_group_is_priced_guest_by_guest(): void
    {
        $guests = [
            $this->local('800101', 'GOVERNMENT', 1, 'M'), $this->local('850202', 'GOVERNMENT', 2, 'F'), $this->local('900303', 'GOVERNMENT', 3, 'F'),
            $this->local('160404', 'GOVERNMENT', 4, 'M'), // 10 on arrival: Cat A
            $this->local('220505', 'GOVERNMENT', 5, 'F'), // 4 on arrival: Cat A (under 6 pay the 6-12 rate)
            $this->local('100606', 'GOVERNMENT', 6, 'M'), // 16 on arrival: Cat B
            $this->foreigner('1980-07-07', 'RESEARCHER', 'F'), $this->foreigner('1979-08-08', 'RESEARCHER', 'M', 'Japan'), // Cat F
        ];
        $this->post(route('booking.store'), $this->tour([], [], $guests))->assertSessionHasNoErrors()->assertRedirect();

        $booking = Booking::with('priceLines', 'guests.visitorCategory')->latest('id')->firstOrFail();
        $this->assertSame(['CAT_C', 'CAT_C', 'CAT_C', 'CAT_A', 'CAT_A', 'CAT_B', 'CAT_F', 'CAT_F'], $booking->guests->pluck('visitorCategory.code')->all());
        $this->assertSame([10, 4, 16], $booking->guests->slice(3, 3)->pluck('age')->values()->all());
        $this->assertSame([5, 3], [$booking->num_adults, $booking->num_children]);
        $summary = $booking->tour_config['guests_summary'];
        $this->assertSame([8, 5, 3, 4, 4, 6, 2], [$summary['total'], $summary['adults'], $summary['children'], $summary['male'], $summary['female'], $summary['local'], $summary['international']]);
        $this->assertSame(['Government / Organization / NGOs' => 6, 'Researcher / Research Assistant / Look-See Visit' => 2], $summary['types']);

        $line = fn (string $start) => $booking->priceLines->first(fn ($l) => str_starts_with($l->description, $start));
        // Per-guest fees at each category's rate.
        $this->assertSame($this->rate('Conservation Fee', 'CAT_A'), $line('Conservation Fee (Cat A: 2 guests')->unit_price);
        $this->assertSame($this->rate('Conservation Fee', 'CAT_F'), $line('Conservation Fee (Cat F: 2 guests')->unit_price);
        // The bench fee for the two researchers only.
        $this->assertSame('Bench Fee (Cat F: 2 guests × 2 nights)', $line('Bench Fee')->description);
        $this->assertSame(1, $booking->priceLines->filter(fn ($l) => str_starts_with($l->description, 'Bench Fee'))->count());
        // Rooms and guides at the highest category rate in the group.
        $this->assertSame($this->rate('Deluxe', 'CAT_F'), $line('Deluxe')->unit_price);
        $this->assertSame($this->rate('Ranger', 'CAT_F'), $line('Ranger')->unit_price);

        // Tourism tax per room for the 2 international guests only: one room (two to a room) x 2 nights.
        $quotation = Quotation::with('lines')->sole();
        $this->assertSame(Money::format(Money::cents($this->card->ttx_per_night_intl) * 1 * 2), $quotation->ttx_amount);
        $this->assertSame(1, $quotation->ttx_rooms);
        $this->assertSame([5, 3, 2], [$quotation->adults, $quotation->children, $quotation->intl_pax]);
        $this->assertSame($this->category('CAT_F'), $quotation->visitor_category_id);
        $this->assertTrue($quotation->lines->contains(fn ($l) => $l->visitor_category_id === $this->category('CAT_A')));

        // Staff see the guest list and each copy, and can edit the quotation line by line.
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'all_areas' => true]);
        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Guest list')->assertSee('160404-12-0041');
        $this->get(route('admin.bookings.guests.document', [$booking, $booking->guests->first()]))->assertOk();
        $this->get(route('admin.rates.quotations.show', $quotation))->assertOk()->assertSee('(Cat A)', false);
        $payload = [
            'card' => $this->card->id, 'area' => $this->danum->id, 'client_name' => $quotation->client_name,
            'arrival_date' => '2026-07-10', 'departure_date' => '2026-07-12', 'visitor_category_id' => $quotation->visitor_category_id,
            'adults' => 5, 'children' => 3, 'intl_pax' => 2, 'booking_ref' => $booking->booking_ref,
            'lines' => $quotation->lines->map(fn ($l) => ['customised_item_id' => $l->customised_item_id, 'visitor_category_id' => $l->visitor_category_id, 'qty' => $l->qty])->all(),
        ];
        $total = $quotation->total;
        $this->put(route('admin.rates.quotations.update', $quotation), $payload)->assertSessionHasNoErrors();
        $this->assertSame($total, $quotation->fresh()->total);
        $this->assertSame($total, $booking->fresh()->total_amount);
    }

    public function test_guests_need_valid_ids_and_their_own_uploaded_copies(): void
    {
        $guest = $this->local('900101');
        $bad = ['id_no' => '901301-12-1231'] + $guest; // no 13th month
        $this->post(route('booking.store'), $this->tour([], [], [$bad]))->assertSessionHasErrors('tour.guests.0.id_no');
        $this->post(route('booking.store'), $this->tour([], [], [['type' => ''] + $guest]))->assertSessionHasErrors('tour.guests.0.type');
        $this->post(route('booking.store'), $this->tour([], [], [$guest, $guest]))->assertSessionHasErrors('tour.guests.1.id_no');
        $this->post(route('booking.store'), $this->tour([], [], [['nationality' => 'Malaysia'] + $this->foreigner('1990-01-01')]))->assertSessionHasErrors('tour.guests.0.nationality');
        $this->post(route('booking.store'), $this->tour([], [], [['dob' => ''] + $this->foreigner('1990-01-01')]))->assertSessionHasErrors('tour.guests.0.dob');

        // Every guest needs a copy, uploaded from this browser.
        $this->post(route('booking.store'), $this->tour([], [], [['document' => ''] + $guest]))->assertSessionHasErrors('tour.guests.0.document');
        $this->post(route('booking.store'), $this->tour([], [], [['document' => Str::random(40).'.jpg'] + $guest]))->assertSessionHasErrors('tour.guests.0.document');
        $this->assertSame(0, Booking::count());
    }

    public function test_a_copy_is_uploaded_on_its_own_and_unused_copies_are_deleted(): void
    {
        $token = $this->postJson(route('booking.guest-document'), ['document' => UploadedFile::fake()->image('mykad.jpg', 600, 400)])
            ->assertOk()->json('token');
        Storage::disk('local')->assertExists(GuestDocuments::PENDING.'/'.$token);
        $this->assertContains($token, session('guest_document_tokens'));

        $this->postJson(route('booking.guest-document'), ['document' => UploadedFile::fake()->createWithContent('id.jpg', '<?php echo 1;')])
            ->assertStatus(422)->assertJsonValidationErrors('document');

        touch(Storage::disk('local')->path(GuestDocuments::PENDING.'/'.$token), now()->subDays(2)->getTimestamp());
        $this->artisan('guests:prune-documents')->assertSuccessful();
        Storage::disk('local')->assertMissing(GuestDocuments::PENDING.'/'.$token);
    }

    public function test_mykad_numbers_are_read(): void
    {
        $today = Carbon::parse('2026-06-01');
        $this->assertSame(['080312-12-1235', '2008-03-12', 'M'], [GuestId::myKad('080312121235', $today)['number'], GuestId::myKad('080312121235', $today)['dob']->toDateString(), GuestId::myKad('080312121235', $today)['gender']]);
        $this->assertSame(['1975-12-31', 'F'], [GuestId::myKad('751231-14-5678', $today)['dob']->toDateString(), GuestId::myKad('751231-14-5678', $today)['gender']]);
        $this->assertNull(GuestId::myKad('080230-12-1235', $today)); // no 30 February
        $this->assertNull(GuestId::myKad('080312-00-1235', $today)); // unused place code
        $this->assertNull(GuestId::myKad('12345', $today));
        $this->assertSame(['CAT_A', 'CAT_A', 'CAT_B', 'CAT_C', 'CAT_D', 'CAT_E', 'CAT_F'], [
            CustomisedTour::categoryCodeFor(false, 3), CustomisedTour::categoryCodeFor(false, 12), CustomisedTour::categoryCodeFor(false, 17), CustomisedTour::categoryCodeFor(false, 18),
            CustomisedTour::categoryCodeFor(true, 5), CustomisedTour::categoryCodeFor(true, 13), CustomisedTour::categoryCodeFor(true, 60),
        ]);
    }

    public function test_the_estimate_needs_no_nationality_and_foreign_groups_pay_tourism_tax(): void
    {
        $data = $this->tour([], [], [$this->foreigner('1990-05-01'), $this->foreigner('1985-01-20', 'GOVERNMENT', 'M', 'JP')]);
        unset($data['contact_nationality'], $data['contact_name'], $data['contact_email'], $data['contact_phone']);

        $quote = $this->postJson(route('booking.quote'), $data)->assertOk()->json();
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
        // Accommodation needs a night; a guide type is needed; guests are needed.
        $this->post(route('booking.store'), $this->tour([], ['check_out_date' => '2026-07-10']))->assertSessionHasErrors('tour.accommodation_item_id');
        $this->post(route('booking.store'), $this->tour(['guide_item_id' => '']))->assertSessionHasErrors('tour.guide_item_id');
        $this->post(route('booking.store'), $this->tour([], [], []))->assertSessionHasErrors('tour.guests');
        // An item from the automatic charges can't be chosen as a quantity.
        $this->post(route('booking.store'), $this->tour(['items' => [$this->item('Conservation Fee') => 3]]))->assertSessionHasErrors();

        // Own food is fine in the hostel.
        $this->post(route('booking.store'), $this->tour(['accommodation_item_id' => $this->item('Hostel'), 'meals' => [0 => ['OWN']]]))->assertSessionDoesntHaveErrors();
    }

    public function test_a_one_day_tour_and_large_groups(): void
    {
        $this->post(route('booking.store'), $this->tour(
            ['accommodation_item_id' => '', 'meals' => [0 => ['L', 'TEA']]],
            ['check_out_date' => '2026-07-10'],
            array_map(fn ($i) => $this->local('900101', 'RESEARCHER', $i), range(1, 45)),
        ))->assertSessionDoesntHaveErrors()->assertRedirect();

        $booking = Booking::latest('id')->first();
        $this->assertSame(8, $booking->tour_config['guides']); // 45 guests: 8 guides
        $this->assertFalse($booking->priceLines->contains(fn ($l) => str_starts_with($l->description, 'Bench Fee'))); // no night
    }

    public function test_an_area_without_items_still_asks_for_a_quotation(): void
    {
        $imbak = ConservationArea::where('code', 'ICCA')->firstOrFail();
        $this->postJson(route('booking.quote'), $this->tour([], ['conservation_area_id' => $imbak->id]))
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
            'adults' => 8, 'children' => 0, 'booking_ref' => $booking->booking_ref,
            'lines' => $quotation->lines->map(fn ($l) => ['customised_item_id' => $l->customised_item_id, 'qty' => $l->qty])->all(),
        ];

        // Compulsory fees and direct costs can't be discounted: only the 2640.00 of rooms and user charges can.
        $this->actingAs($admin)->put(route('admin.rates.quotations.update', $quotation), $payload + ['discount_amount' => 2700, 'discount_reference' => 'YS/1'])
            ->assertSessionHasErrors('discount_amount');

        $this->put(route('admin.rates.quotations.update', $quotation), $payload + ['discount_amount' => 300, 'discount_reference' => 'YS/2026/7'])
            ->assertSessionHasNoErrors();
        // 5240 - 300 = 4940; admin 247; SST 8% of 5187 = 414.96; total 5601.96.
        $this->assertSame('5601.96', $booking->fresh()->total_amount);
        $this->assertTrue($booking->fresh()->priceLines->contains('description', 'Discount (YS/2026/7)'));

        // Once paid, the booking keeps its price.
        $booking->update(['payment_status' => 'paid']);
        $this->put(route('admin.rates.quotations.update', $quotation), $payload)->assertSessionHasNoErrors();
        $this->assertSame('5601.96', $booking->fresh()->total_amount);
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

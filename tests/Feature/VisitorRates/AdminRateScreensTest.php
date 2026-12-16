<?php

namespace Tests\Feature\VisitorRates;

use App\Models\AddOnItem;
use App\Models\ConservationArea;
use App\Models\CustomisedItem;
use App\Models\CustomisedItemRate;
use App\Models\DayVisitRate;
use App\Models\PackageComponent;
use App\Models\PackageItemRate;
use App\Models\PackagePrice;
use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\RateChangeLog;
use App\Models\RateRoomType;
use App\Models\User;
use App\Models\VisitorCategory;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRateScreensTest extends TestCase
{
    use RefreshDatabase;

    private RateCard $active;

    private ConservationArea $danum;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->active = RateCard::sole();
        $this->danum = ConservationArea::where('code', 'DVCA')->sole();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'all_areas' => true]);
    }

    private function draft(): RateCard
    {
        $this->actingAs($this->admin)->post(route('admin.rates.cards.clone', $this->active), [
            'name' => 'Visitor Rates 2027', 'year' => 2027, 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31',
        ])->assertRedirect();

        return RateCard::where('status', RateCard::DRAFT)->sole();
    }

    private function breakfast(RateCard $card, string $market = 'LOCAL'): PackageItemRate
    {
        return PackageItemRate::where('rate_card_id', $card->id)->where('market', $market)
            ->whereRelation('rateItem', 'code', 'BREAKFAST')->whereNull('rate_room_type_id')->sole();
    }

    public function test_every_screen_renders_for_admins(): void
    {
        $this->actingAs($this->admin);
        $q = ['card' => $this->active->id, 'area' => $this->danum->id];

        foreach ([
            route('admin.rates.cards.index'),
            route('admin.rates.booking-types.index'),
            route('admin.rates.charges.edit', $q),
            route('admin.rates.day-visit.index', ['card' => $this->active->id, 'area' => ConservationArea::where('code', 'ICCA')->value('id')]),
            route('admin.rates.package-rates.index', $q),
            route('admin.rates.package-rates.index', $q + ['market' => 'INTL']),
            route('admin.rates.package-formula.index', $q),
            route('admin.rates.package-prices.index', $q),
            route('admin.rates.package-prices.index', $q + ['print' => 1]),
            route('admin.rates.add-ons.index', $q),
            route('admin.rates.customised.index', $q),
            route('admin.rates.quotations.index'),
            route('admin.rates.quotations.create', $q),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('admin.rates.package-prices.index', $q))->assertSee('2,073.60')->assertSee('Superior Deluxe');
        $this->get(route('admin.rates.day-visit.index', ['area' => ConservationArea::where('code', 'SCCA')->value('id')]))->assertSee('FOC');
    }

    public function test_staff_and_guests_cannot_open_the_rates_screens(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF, 'all_areas' => true]))
            ->get(route('admin.rates.cards.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->get(route('admin.rates.package-prices.index'))->assertForbidden();
    }

    public function test_sidebar_shows_the_visitor_rates_group_to_admins(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertSee('Visitor Rates')->assertSee(route('admin.rates.package-prices.index'));
    }

    // ---------- D1 ----------

    public function test_clone_copies_every_rate_and_applies_the_increase(): void
    {
        $this->actingAs($this->admin)->post(route('admin.rates.cards.clone', $this->active), [
            'name' => 'Visitor Rates 2027', 'year' => 2027, 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31',
            'increase_pct' => 10,
        ])->assertRedirect(route('admin.rates.cards.index'));

        $draft = RateCard::where('name', 'Visitor Rates 2027')->sole();
        $this->assertSame(RateCard::DRAFT, $draft->status);
        $this->assertSame($this->active->id, $draft->cloned_from_id);

        foreach (['day_visit_rates' => 25, 'package_item_rates' => 75, 'package_components' => 9, 'child_room_rules' => 10,
            'add_on_items' => 7, 'customised_items' => 43, 'package_prices' => 78] as $table => $count) {
            $this->assertSame($count, \DB::table($table)->where('rate_card_id', $draft->id)->count(), $table);
        }
        $this->assertSame(252, CustomisedItemRate::whereHas('item', fn ($q) => $q->where('rate_card_id', $draft->id))->count());

        $this->assertSame('61.60', $this->breakfast($draft)->adult_rate);      // 56 + 10%
        $this->assertSame('25.30', $this->breakfast($draft)->child_rate);      // 23 + 10%
        $this->assertSame('56.00', $this->breakfast($this->active)->adult_rate); // source untouched
        $this->assertTrue(RateChangeLog::where('rate_card_id', $draft->id)->where('field_name', '(created)')->exists());
    }

    public function test_activate_archives_the_overlapping_active_card(): void
    {
        $draft = $this->draft();
        $draft->update(['valid_from' => '2026-07-01', 'valid_to' => '2027-06-30']);

        $this->actingAs($this->admin)->post(route('admin.rates.cards.activate', $draft), [])->assertSessionHasErrors('confirm');
        $this->post(route('admin.rates.cards.activate', $draft), ['confirm' => 1])->assertRedirect();

        $this->assertSame(RateCard::ACTIVE, $draft->fresh()->status);
        $this->assertSame($this->admin->id, $draft->fresh()->approved_by);
        $this->assertNotNull($draft->fresh()->approved_at);
        $this->assertSame(RateCard::ARCHIVED, $this->active->fresh()->status);
    }

    public function test_activate_keeps_a_non_overlapping_active_card(): void
    {
        $draft = $this->draft(); // 2027: no overlap with 2026

        $this->actingAs($this->admin)->post(route('admin.rates.cards.activate', $draft), ['confirm' => 1]);

        $this->assertSame(RateCard::ACTIVE, $this->active->fresh()->status);
        $this->assertSame(RateCard::ACTIVE, $draft->fresh()->status);
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $this->actingAs($this->admin)->delete(route('admin.rates.cards.destroy', $this->active))->assertSessionHas('error');
        $this->assertModelExists($this->active);

        $draft = $this->draft();
        $this->delete(route('admin.rates.cards.destroy', $draft))->assertRedirect();
        $this->assertModelMissing($draft);
        $this->assertSame(0, PackageItemRate::where('rate_card_id', $draft->id)->count());
    }

    // ---------- Read-only rules ----------

    public function test_active_card_is_read_only_for_admins(): void
    {
        $row = DayVisitRate::where('rate_card_id', $this->active->id)->first();

        $this->actingAs($this->admin)->get(route('admin.rates.day-visit.index', ['card' => $this->active->id, 'area' => $row->conservation_area_id]))
            ->assertSee('Read-only');
        $this->put(route('admin.rates.day-visit.update'), [
            'card' => $this->active->id,
            'rates' => [$row->id => ['malaysian_rate' => 99, 'non_malaysian_rate' => 99]],
        ])->assertSessionHas('error');

        $this->assertSame($row->malaysian_rate, $row->fresh()->malaysian_rate);
    }

    public function test_super_admin_may_edit_the_active_card_after_confirming(): void
    {
        $row = DayVisitRate::where('rate_card_id', $this->active->id)->first();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]));
        $payload = ['card' => $this->active->id, 'rates' => [$row->id => ['malaysian_rate' => '12.5', 'non_malaysian_rate' => $row->non_malaysian_rate]]];

        $this->put(route('admin.rates.day-visit.update'), $payload)->assertSessionHasErrors('confirm_active');
        $this->assertNotSame('12.50', $row->fresh()->malaysian_rate);

        $this->put(route('admin.rates.day-visit.update'), $payload + ['confirm_active' => 1])->assertSessionHas('success');
        $this->assertSame('12.50', $row->fresh()->malaysian_rate);

        $log = RateChangeLog::where('table_name', 'day_visit_rates')->where('record_id', $row->id)->sole();
        $this->assertSame(['malaysian_rate', $row->malaysian_rate, '12.50'], [$log->field_name, $log->old_value, $log->new_value]);
        $this->assertSame(auth()->id(), $log->changed_by);
    }

    public function test_archived_card_cannot_be_edited_even_by_super_admin(): void
    {
        $this->active->update(['status' => RateCard::ARCHIVED]);
        $row = DayVisitRate::first();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]))
            ->put(route('admin.rates.day-visit.update'), [
                'card' => $this->active->id, 'confirm_active' => 1,
                'rates' => [$row->id => ['malaysian_rate' => 1, 'non_malaysian_rate' => 1]],
            ])->assertSessionHas('error');
    }

    // ---------- D2 ----------

    public function test_booking_types_grid_saves_and_logs(): void
    {
        $danumTypes = fn () => $this->danum->bookingTypes()->wherePivot('is_active', true)->pluck('code')->sort()->values()->all();
        $this->assertSame(['CUSTOMISED', 'PACKAGE'], $danumTypes());

        $offers = [];
        foreach (ConservationArea::with('bookingTypes')->get() as $area) {
            foreach ($area->bookingTypes as $type) {
                if ($type->pivot->is_active) {
                    $offers[$area->id][$type->id] = 1;
                }
            }
        }
        $dayVisit = \App\Models\BookingType::where('code', 'DAY_VISIT')->value('id');
        $offers[$this->danum->id][$dayVisit] = 1;

        $this->actingAs($this->admin)->put(route('admin.rates.booking-types.update'), ['offers' => $offers])->assertSessionHas('success', 'Saved 1 change(s).');

        $this->assertSame(['CUSTOMISED', 'DAY_VISIT', 'PACKAGE'], $danumTypes());
        $this->assertTrue(RateChangeLog::whereNull('rate_card_id')->where('field_name', 'DAY_VISIT offered')->exists());
    }

    // ---------- D3 ----------

    public function test_charges_save_and_regenerate(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->admin)->put(route('admin.rates.charges.update'), [
            'card' => $draft->id, 'name' => $draft->name, 'year' => 2027, 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31',
            'admin_charge_pct' => 5, 'sst_pct' => 6, 'round_up_to' => 10, 'ttx_per_night_intl' => 10, 'regenerate' => 1,
        ])->assertRedirect(route('admin.rates.package-prices.index', ['card' => $draft->id]))->assertSessionHas('regenerated');

        $this->assertSame('6.00', $draft->fresh()->sst_pct);
        $price = PackagePrice::where('rate_card_id', $draft->id)->where('market', 'LOCAL')->where('occupancy', 'SINGLE')
            ->whereRelation('roomType', 'code', 'SUPDLX')->whereRelation('stayDuration', 'code', '3D2N')->sole();
        $this->assertSame('115.20', $price->sst_amount); // 1920 x 6%
    }

    public function test_charges_validation(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->admin)->put(route('admin.rates.charges.update'), [
            'card' => $draft->id, 'name' => '', 'year' => 2027, 'valid_from' => '2027-12-31', 'valid_to' => '2027-01-01',
            'admin_charge_pct' => 101, 'sst_pct' => -1, 'round_up_to' => '10.555', 'ttx_per_night_intl' => 'abc',
        ])->assertSessionHasErrors(['name', 'valid_to', 'admin_charge_pct', 'sst_pct', 'round_up_to', 'ttx_per_night_intl']);
    }

    // ---------- D4 ----------

    public function test_day_visit_validation_rejects_bad_amounts(): void
    {
        $draft = $this->draft();
        $row = DayVisitRate::where('rate_card_id', $draft->id)->first();

        foreach (['-1', '1.234', 'free', ''] as $bad) {
            $this->actingAs($this->admin)->put(route('admin.rates.day-visit.update'), [
                'card' => $draft->id, 'rates' => [$row->id => ['malaysian_rate' => $bad, 'non_malaysian_rate' => 5]],
            ])->assertSessionHasErrors("rates.{$row->id}.malaysian_rate");
        }
    }

    public function test_day_visit_extra_item_and_copy(): void
    {
        $draft = $this->draft();
        $tali = ConservationArea::where('code', 'TRCA')->value('id');
        $danumId = $this->danum->id;

        $this->actingAs($this->admin)->post(route('admin.rates.day-visit.store'), [
            'card' => $draft->id, 'area' => $tali, 'item_name' => 'River Cruise', 'malaysian_rate' => 15, 'non_malaysian_rate' => 30,
        ])->assertSessionHas('success');
        $this->assertTrue(DayVisitRate::where('rate_card_id', $draft->id)->where('item_name', 'River Cruise')->whereNull('visitor_category_id')->exists());

        $this->post(route('admin.rates.day-visit.copy'), ['card' => $draft->id, 'area' => $danumId, 'from_area' => $tali])->assertSessionHas('success');
        $this->assertSame(7, DayVisitRate::where('rate_card_id', $draft->id)->where('conservation_area_id', $danumId)->count());
        $this->assertSame(0, DayVisitRate::where('rate_card_id', $this->active->id)->where('conservation_area_id', $danumId)->count());
    }

    // ---------- D5 ----------

    public function test_package_item_rates_save_room_grid_items_and_child_rule(): void
    {
        $draft = $this->draft();
        $breakfast = $this->breakfast($draft);
        $std = RateRoomType::where('code', 'STD')->sole();
        $durations = \App\Models\StayDuration::pluck('id', 'code');
        $room = fn ($dur) => PackageItemRate::where('rate_card_id', $draft->id)->where('market', 'LOCAL')
            ->whereRelation('rateItem', 'code', 'ROOM')->where('rate_room_type_id', $std->id)->where('stay_duration_id', $durations[$dur])->first();

        $this->actingAs($this->admin)->put(route('admin.rates.package-rates.update'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'market' => 'LOCAL',
            'room' => [$std->id => [
                $durations['3D2N'] => ['adult' => '240', 'child' => '182'],
                $durations['5D4N'] => ['adult' => '', 'child' => ''],
            ]],
            'child_rule' => [$std->id => 'KID_SHARED'],
            'rates' => [$breakfast->id => ['adult_rate' => '60', 'child_rate' => '23']],
        ])->assertSessionHas('success');

        $this->assertSame('240.00', $room('3D2N')->adult_rate);
        $this->assertNull($room('5D4N'));
        $this->assertSame('60.00', $breakfast->fresh()->adult_rate);
        $this->assertSame('KID_SHARED', \App\Models\ChildRoomRule::where('rate_card_id', $draft->id)->where('market', 'LOCAL')->where('rate_room_type_id', $std->id)->value('basis'));
    }

    public function test_package_item_override_add_remove_and_increase(): void
    {
        $draft = $this->draft();
        $lunch = \App\Models\RateItem::where('code', 'LUNCH')->value('id');
        $tent = RateRoomType::where('code', 'TENT')->value('id');

        $this->actingAs($this->admin)->post(route('admin.rates.package-rates.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'market' => 'LOCAL',
            'rate_item_id' => $lunch, 'rate_room_type_id' => $tent, 'adult_rate' => 64, 'child_rate' => 20,
        ])->assertSessionHas('success');
        $override = PackageItemRate::where('rate_card_id', $draft->id)->where('rate_item_id', $lunch)->where('rate_room_type_id', $tent)->sole();

        // Same key again is refused.
        $this->post(route('admin.rates.package-rates.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'market' => 'LOCAL',
            'rate_item_id' => $lunch, 'rate_room_type_id' => $tent, 'adult_rate' => 1, 'child_rate' => 1,
        ])->assertSessionHasErrors('rate_item_id');

        $this->delete(route('admin.rates.package-rates.destroy', $override), ['card' => $draft->id])->assertSessionHas('success');
        $this->assertModelMissing($override);

        $this->post(route('admin.rates.package-rates.increase'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'market' => 'INTL', 'increase_pct' => '2.5',
        ])->assertSessionHas('success');
        $this->assertSame('100.45', $this->breakfast($draft, 'INTL')->adult_rate); // 98 + 2.5% = 100.45
        $this->assertSame('56.00', $this->breakfast($draft, 'LOCAL')->adult_rate);  // other market untouched
    }

    // ---------- D6 ----------

    public function test_package_formula_update_add_and_remove(): void
    {
        $draft = $this->draft();
        $trek = PackageComponent::where('rate_card_id', $draft->id)->whereRelation('rateItem', 'code', 'TREK')->sole();

        $this->actingAs($this->admin)->put(route('admin.rates.package-formula.update'), [
            'card' => $draft->id, 'area' => $this->danum->id,
            'components' => [$trek->id => ['qty_basis' => 'FIXED', 'qty_fixed' => '', 'sort_order' => 8]],
        ])->assertSessionHasErrors();

        $this->put(route('admin.rates.package-formula.update'), [
            'card' => $draft->id, 'area' => $this->danum->id,
            'components' => [$trek->id => ['qty_basis' => 'FIXED', 'qty_fixed' => '2', 'sort_order' => 8]],
        ])->assertSessionHas('success');
        $this->assertSame(['FIXED', '2.00'], [$trek->fresh()->qty_basis, $trek->fresh()->qty_fixed]);

        $nightDrive = \App\Models\RateItem::where('code', 'NIGHT_DRIVE')->value('id');
        $this->post(route('admin.rates.package-formula.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'rate_item_id' => $nightDrive, 'qty_basis' => 'NIGHTS',
        ])->assertSessionHas('success');
        $this->post(route('admin.rates.package-formula.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'rate_item_id' => $nightDrive, 'qty_basis' => 'NIGHTS',
        ])->assertSessionHasErrors('rate_item_id');

        $this->delete(route('admin.rates.package-formula.destroy', $trek), ['card' => $draft->id])->assertSessionHas('success');
        $this->assertModelMissing($trek);
    }

    // ---------- D7 ----------

    public function test_regenerate_reports_changed_totals(): void
    {
        $draft = $this->draft();
        $this->breakfast($draft)->update(['adult_rate' => 60]);

        $this->actingAs($this->admin)->post(route('admin.rates.package-prices.regenerate'), ['card' => $draft->id, 'area' => $this->danum->id])
            ->assertSessionHas('regenerated');

        $this->get(route('admin.rates.package-prices.index', ['card' => $draft->id, 'area' => $this->danum->id]))
            ->assertSee('final total(s) changed by the last regeneration')
            ->assertSee('2,073.60')->assertSee('2,084.40');
    }

    public function test_manual_override_needs_a_reason_and_can_be_removed(): void
    {
        $draft = $this->draft();
        $price = PackagePrice::where('rate_card_id', $draft->id)->first();

        $this->actingAs($this->admin)->put(route('admin.rates.package-prices.override', $price), [
            'card' => $draft->id, 'manual_override_total' => 1500,
        ])->assertSessionHasErrors('override_reason');

        $this->put(route('admin.rates.package-prices.override', $price), [
            'card' => $draft->id, 'manual_override_total' => 1500, 'override_reason' => 'Group promotion',
        ])->assertSessionHas('success');
        $this->assertSame(['1500.00', 'Group promotion'], [$price->fresh()->manual_override_total, $price->fresh()->override_reason]);

        $this->get(route('admin.rates.package-prices.index', ['card' => $draft->id]))->assertSee("RM 1,500.00");

        $this->delete(route('admin.rates.package-prices.override.clear', $price), ['card' => $draft->id])->assertSessionHas('success');
        $this->assertNull($price->fresh()->manual_override_total);
    }

    public function test_price_list_exports_to_excel(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.rates.package-prices.export', [
            'card' => $this->active->id, 'area' => $this->danum->id, 'market' => 'LOCAL',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    // ---------- D8 ----------

    public function test_add_ons_update_and_add(): void
    {
        $draft = $this->draft();
        $walk = AddOnItem::where('rate_card_id', $draft->id)->where('code', 'NIGHT_WALK')->sole();
        $row = fn ($over = []) => $over + ['name' => $walk->name, 'unit' => 'pax', 'malaysian_rate' => 65, 'non_malaysian_rate' => 70,
            'min_pax' => 3, 'max_pax' => '', 'min_days' => '', 'is_active' => 1];

        $this->actingAs($this->admin)->put(route('admin.rates.add-ons.update'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'addons' => [$walk->id => $row(['unit' => 'boat'])],
        ])->assertSessionHasErrors("addons.{$walk->id}.unit");

        $this->put(route('admin.rates.add-ons.update'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'transfer_schedule_note' => 'Daily 9:30am',
            'addons' => [$walk->id => $row(['is_active' => null])],
        ])->assertSessionHas('success');
        $walk->refresh();
        $this->assertSame(['65.00', '70.00', false], [$walk->malaysian_rate, $walk->non_malaysian_rate, $walk->is_active]);
        $this->assertSame('Daily 9:30am', $draft->fresh()->transfer_schedule_note);

        $this->post(route('admin.rates.add-ons.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'name' => 'Canopy Walk', 'unit' => 'pax',
            'malaysian_rate' => 30, 'non_malaysian_rate' => 50, 'min_pax' => 4, 'max_pax' => 2,
        ])->assertSessionHasErrors('max_pax');
        $this->post(route('admin.rates.add-ons.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'name' => 'Canopy Walk', 'unit' => 'pax',
            'malaysian_rate' => 30, 'non_malaysian_rate' => 50,
        ])->assertSessionHas('success');
        $this->assertTrue(AddOnItem::where('rate_card_id', $draft->id)->where('code', 'CANOPY_WALK')->exists());
    }

    // ---------- D9 ----------

    public function test_customised_rates_blank_means_not_offered(): void
    {
        $draft = $this->draft();
        $item = CustomisedItem::with('rates')->where('rate_card_id', $draft->id)->where('name', 'Superior Deluxe')->sole();
        $cats = VisitorCategory::forUsage('CUSTOMISED')->pluck('id', 'code');

        $rates = [];
        foreach ($cats as $code => $id) {
            $rates[$id] = $item->rates->firstWhere('visitor_category_id', $id)?->rate;
        }
        $rates[$cats['CAT_A']] = '';       // stop offering
        $rates[$cats['CAT_F']] = '320';    // newly offered
        $rates[$cats['CAT_B']] = '210.5';  // changed

        $this->actingAs($this->admin)->put(route('admin.rates.customised.update'), [
            'card' => $draft->id, 'area' => $this->danum->id,
            'items' => [$item->id => ['name' => $item->name, 'unit' => $item->unit, 'is_active' => 1]],
            'rates' => [$item->id => $rates],
        ])->assertSessionHas('success', 'Saved 3 change(s).');

        $now = CustomisedItemRate::where('customised_item_id', $item->id)->pluck('rate', 'visitor_category_id');
        $this->assertArrayNotHasKey($cats['CAT_A'], $now->all());
        $this->assertSame('320.00', $now[$cats['CAT_F']]);
        $this->assertSame('210.50', $now[$cats['CAT_B']]);
    }

    public function test_customised_item_can_be_added(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->admin)->post(route('admin.rates.customised.store'), [
            'card' => $draft->id, 'area' => $this->danum->id, 'section' => 'Dining', 'name' => 'Packed Lunch', 'unit' => 'person-day',
        ])->assertSessionHas('success');

        $this->assertTrue(CustomisedItem::where('rate_card_id', $draft->id)->where('name', 'Packed Lunch')->exists());
    }

    public function test_quotation_totals_follow_the_quotation_sheet(): void
    {
        $catD = VisitorCategory::where('code', 'CAT_D')->value('id'); // foreign: tourism tax applies
        $item = fn ($name) => CustomisedItem::where('rate_card_id', $this->active->id)->where('name', $name)->value('id');

        $this->actingAs($this->admin)->post(route('admin.rates.quotations.store'), [
            'card' => $this->active->id, 'area' => $this->danum->id, 'client_name' => 'Example International School',
            'arrival_date' => '2026-03-01', 'departure_date' => '2026-03-03',
            'visitor_category_id' => $catD, 'adults' => 4, 'children' => 1,
            'lines' => [
                ['customised_item_id' => $item('Superior Deluxe'), 'qty' => 2], // 270 x 2 = 540
                ['customised_item_id' => $item('Breakfast'), 'qty' => 10],      // 45 x 10 = 450
            ],
            'discount_amount' => 90, 'discount_reference' => 'YS/2026/001', 'deposit' => 100,
        ])->assertRedirect();

        $q = Quotation::with('lines')->sole();
        $this->assertSame('QT-2026-0001', $q->quotation_no);
        $this->assertSame([2, 1], [$q->nights, $q->guides]);
        $this->assertSame(
            // Tourism tax per room: 5 international guests, blank rooms = 3 (two to a room) x 2 nights x RM10.
            ['990.00', '90.00', '45.00', '945.00', '75.60', '60.00', '1080.60', '980.60'],
            [$q->subtotal, $q->discount_amount, $q->admin_charge, $q->total_before_sst, $q->sst_amount, $q->ttx_amount, $q->total, $q->balance],
        );
        $this->assertSame(['270.00', '540.00'], [$q->lines[0]->rate, $q->lines[0]->amount]);

        $this->assertSame(3, $q->ttx_rooms);
        $this->get(route('admin.rates.quotations.show', $q))->assertOk()->assertSee('1,080.60')->assertSee('3 rooms × 2 nights');
        $this->get(route('admin.rates.quotations.show', [$q, 'print' => 1]))->assertOk()->assertSee('Balance payable');

        // A later rate change does not alter the saved quotation.
        CustomisedItemRate::where('customised_item_id', $item('Superior Deluxe'))->update(['rate' => 999]);
        $this->assertSame('1080.60', $q->fresh()->total);
    }

    public function test_quotation_tourism_tax_uses_the_rooms_entered(): void
    {
        $catD = VisitorCategory::where('code', 'CAT_D')->value('id');
        $item = CustomisedItem::where('rate_card_id', $this->active->id)->where('name', 'Breakfast')->value('id');
        $post = fn (array $extra) => $this->actingAs($this->admin)->post(route('admin.rates.quotations.store'), $extra + [
            'card' => $this->active->id, 'area' => $this->danum->id, 'client_name' => 'Rooms test',
            'arrival_date' => '2026-03-01', 'departure_date' => '2026-03-04',
            'visitor_category_id' => $catD, 'adults' => 4, 'children' => 0,
            'lines' => [['customised_item_id' => $item, 'qty' => 1]],
        ]);

        // 4 guests in 4 rooms x 3 nights x RM10.
        $post(['ttx_rooms' => 4])->assertRedirect();
        $this->assertSame(['120.00', 4], [Quotation::latest('id')->first()->ttx_amount, Quotation::latest('id')->first()->ttx_rooms]);
        // Never more rooms than international guests.
        $post(['ttx_rooms' => 9])->assertRedirect();
        $this->assertSame('120.00', Quotation::latest('id')->first()->ttx_amount);
        // No international guests: no tourism tax.
        $post(['ttx_rooms' => 2, 'intl_pax' => 0])->assertRedirect();
        $this->assertSame(['0.00', null], [Quotation::latest('id')->first()->ttx_amount, Quotation::latest('id')->first()->ttx_rooms]);
    }

    public function test_quotation_validation(): void
    {
        $catA = VisitorCategory::where('code', 'CAT_A')->value('id');
        $catF = VisitorCategory::where('code', 'CAT_F')->value('id');
        $lodge = CustomisedItem::where('rate_card_id', $this->active->id)->where('name', 'Danum Lodge')->value('id');
        $base = [
            'card' => $this->active->id, 'area' => $this->danum->id, 'client_name' => 'Group',
            'arrival_date' => '2026-05-01', 'departure_date' => '2026-05-02', 'adults' => 2, 'children' => 0,
        ];

        $this->actingAs($this->admin);
        // The monthly Tambun Chalet rate has no CAT F rate.
        $monthly = CustomisedItem::where('rate_card_id', $this->active->id)->where('unit', 'room-month')->value('id');
        $this->post(route('admin.rates.quotations.store'), $base + ['visitor_category_id' => $catF, 'lines' => [['customised_item_id' => $monthly, 'qty' => 1]]])
            ->assertSessionHasErrors('lines.0.customised_item_id');
        // A discount needs the letter reference.
        $this->post(route('admin.rates.quotations.store'), $base + ['visitor_category_id' => $catA, 'discount_amount' => 50, 'lines' => [['customised_item_id' => $lodge, 'qty' => 1]]])
            ->assertSessionHasErrors('discount_reference');
        // The rate card must cover the arrival date.
        $this->post(route('admin.rates.quotations.store'), ['arrival_date' => '2027-02-01', 'departure_date' => '2027-02-02'] + $base + ['visitor_category_id' => $catA, 'lines' => [['customised_item_id' => $lodge, 'qty' => 1]]])
            ->assertSessionHasErrors('arrival_date');
        // No items, no visitors.
        $this->post(route('admin.rates.quotations.store'), ['adults' => 0] + $base + ['visitor_category_id' => $catA, 'lines' => []])
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Quotation::count());
    }
}

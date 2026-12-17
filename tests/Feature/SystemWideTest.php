<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\Activity;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Services\Dashboard\Metrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Checkpoint 6: system-wide checks.
 *  - every admin route refuses visitors and customers;
 *  - every admin page opens (or is refused) for every role without an error;
 *  - dashboard figures equal hand-computed values;
 *  - booking pages with personal data are private;
 *  - booking references never repeat.
 */
class SystemWideTest extends TestCase
{
    use RefreshDatabase;

    /** Routes the sweep cannot open with generic data (covered elsewhere). */
    private const SKIP = ['admin.backup.download', 'admin.rates.quotations.show', 'admin.rates.quotations.edit'];

    /** Route parameters filled with an id that does not exist (refusal is 403 or 404). */
    private const ID_ONLY = ['rateCard', 'dayVisitRate', 'packageComponent', 'packagePrice', 'packageItemRate', 'quotation', 'backup'];

    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-06-01 10:00:00');

        $area = ConservationArea::factory()->create(['code' => 'AAA']);
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 4, 'capacity' => 2]);
        $package = Package::factory()->create(['conservation_area_id' => $area->id]);
        $creator = User::factory()->create(['role' => 'super_admin']);
        $this->records = [
            'area' => $area,
            'accommodation_type' => $acc,
            'package' => $package,
            'activity' => Activity::factory()->create(['conservation_area_id' => $area->id]),
            'booking' => Booking::factory()->create(['conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'package_id' => null]),
            'blockedDate' => AvailabilityBlock::create(['accommodation_type_id' => $acc->id, 'start_date' => '2030-07-01', 'end_date' => '2030-07-02', 'reason' => 'Repairs', 'created_by' => $creator->id]),
            'user' => User::factory()->create(['role' => 'staff']),
        ];
        $this->records['enquiry'] = \App\Models\Enquiry::create(['reference' => 'ENQ-20300101-0001', 'name' => 'Test Visitor', 'email' => 'visitor@example.com',
            'phone' => '+60123456789', 'nationality' => 'Malaysian', 'destination' => 'Danum Valley', 'visitors' => 2, 'type' => 'general', 'status' => 'new']);
        $this->records['unit'] = \App\Models\AccommodationUnit::create(['accommodation_type_id' => $acc->id, 'conservation_area_id' => $area->id, 'name' => 'Room 1', 'is_active' => true]);
        $this->records['payment'] = Payment::create(['booking_id' => $this->records['booking']->id, 'conservation_area_id' => $area->id,
            'type' => 'payment', 'amount' => 10, 'method' => 'cash', 'paid_on' => '2030-05-01']);
        $this->records['website'] = \App\Analytics\Models\Website::query()->firstOrFail(); // this site (registered by its migration)
        $this->records['tab'] = 'countries'; // a dashboard tab
        $this->records['format'] = 'xlsx';
        $this->records['destination'] = 'community-based-tourism';
        $this->records['entry'] = \App\Models\ChangelogEntry::create(['source' => 'manual', 'committed_at' => '2030-05-01 01:00:00',
            'title' => 'Manual change', 'summary' => 'Manual change', 'category' => 'data_ops']);
        // A receipt on the booking, so the receipt page has a file to show.
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('receipts/AAA_receipt.pdf', "%PDF-1.4\n%%EOF\n");
        $this->records['booking']->forceFill(['receipt_file' => 'AAA_receipt.pdf', 'receipt_uploaded_at' => now()])->save();
        // A guest with a copy of their MyKad (customised tours).
        \Illuminate\Support\Facades\Storage::disk('local')->put('guest-documents/AAA/1-mykad.pdf', "%PDF-1.4\n%%EOF\n");
        $this->records['guest'] = $this->records['booking']->guests()->create(['full_name' => 'Test Guest', 'ic_passport' => '900101-12-1231',
            'nationality' => 'MY', 'date_of_birth' => '1990-01-01', 'gender' => 'M', 'age' => 40, 'document_file' => 'AAA/1-mykad.pdf']);
        // A complaint in the area, with an attachment to download.
        $this->records['grievance'] = \App\Models\Grievance::create(['reference' => 'GRV-2030-000001', 'name' => 'Test Visitor', 'email' => 'visitor@example.com',
            'phone' => '+60123456789', 'category' => 'service', 'conservation_area_id' => $area->id, 'subject' => 'Late pick-up',
            'description' => 'The transfer was two hours late.', 'status' => 'submitted', 'priority' => 'normal']);
        \Illuminate\Support\Facades\Storage::disk('local')->put('grievances/GRV-2030-000001/a.pdf', "%PDF-1.4\n%%EOF\n");
        $this->records['attachment'] = $this->records['grievance']->attachments()->create(['original_name' => 'ticket.pdf', 'stored_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 15]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<RouteObject> admin routes answering GET */
    private function adminGetRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RouteObject $r) => str_starts_with($r->uri(), 'admin')
            && in_array('GET', $r->methods(), true) && ! in_array($r->getName(), self::SKIP, true)));
    }

    private function urlFor(RouteObject $route): string
    {
        $params = [];
        foreach ($route->parameterNames() as $name) {
            // Rate-card records, backups, quotations and guest documents have their own tests; a missing id is enough here.
            $params[$name] = $this->records[$name] ?? (in_array($name, self::ID_ONLY, true) ? 999999 : $this->fail("No test record for route parameter {{$name}} ({$route->getName()})."));
        }

        return route($route->getName(), $params);
    }

    public function test_every_admin_route_refuses_visitors_and_customers(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin') || ! $route->getName() || in_array($route->getName(), self::SKIP, true)) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $url = $this->urlFor($route);

            auth()->logout();
            $this->call($method, $url)->assertRedirect(route('login'));
            $status = $this->actingAs($customer)->call($method, $url)->getStatusCode();
            $idOnly = array_intersect($route->parameterNames(), self::ID_ONLY) !== [];
            $this->assertContains($status, $idOnly ? [403, 404] : [403], "{$method} {$route->uri()} answered {$status} to a customer.");
            $checked++;
        }

        $this->assertGreaterThan(120, $checked);
    }

    public function test_every_admin_page_opens_or_is_refused_cleanly_for_every_role(): void
    {
        $area = $this->records['area'];
        $users = ['super_admin' => User::factory()->create(['role' => 'super_admin'])];
        foreach (['admin', 'staff', 'viewer'] as $role) {
            $users[$role] = User::factory()->create(['role' => $role]);
            $users[$role]->areas()->attach($area->id);
        }

        $problems = [];
        foreach ($this->adminGetRoutes() as $route) {
            $url = $this->urlFor($route);
            foreach ($users as $role => $user) {
                $status = $this->actingAs($user)->get($url)->getStatusCode();
                $ok = $role === 'super_admin' ? in_array($status, [200, 302], true) : in_array($status, [200, 302, 403], true);
                if (! $ok) {
                    $problems[] = "{$role} GET {$route->uri()} => {$status}";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_dashboard_figures_equal_hand_computed_values(): void
    {
        $area = $this->records['area'];
        $acc = $this->records['accommodation_type'];
        Payment::query()->delete();
        Booking::query()->delete();
        $make = fn (string $status, float $total, string $in) => Booking::factory()->create([
            'conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'package_id' => null,
            'status' => $status, 'total_amount' => $total, 'check_in_date' => $in, 'check_out_date' => Carbon::parse($in)->addDays(2)->toDateString(),
        ]);
        $pending = $make('pending', 1000, '2030-06-10');    // upcoming
        $confirmed = $make('confirmed', 2000, '2030-06-20'); // upcoming, part paid
        $completed = $make('completed', 500, '2030-05-10');  // fully paid
        $cancelled = $make('cancelled', 800, '2030-06-15');  // paid, then 700 refunded (100 deposit kept); not upcoming, no value

        $pay = fn (Booking $b, string $type, float $amount) => Payment::create(['booking_id' => $b->id, 'conservation_area_id' => $area->id,
            'type' => $type, 'amount' => $amount, 'method' => 'cash', 'paid_on' => '2030-05-01']);
        $pay($confirmed, 'payment', 700);
        $pay($completed, 'payment', 500);
        $pay($cancelled, 'payment', 800);
        $pay($cancelled, 'refund', 700);
        // A voided payment counts for nothing.
        Payment::create(['booking_id' => $pending->id, 'conservation_area_id' => $area->id, 'type' => 'payment', 'amount' => 999,
            'method' => 'cash', 'paid_on' => '2030-05-01', 'voided_at' => now(), 'void_reason' => 'Typo']);

        $super = User::factory()->create(['role' => 'super_admin']);
        $metrics = app(Metrics::class);
        $kpis = $metrics->kpis($metrics->filter($super, ['period' => '2030']), $super);

        $this->assertSame([4, 1, 1, 1, 1, 2], [$kpis['reservations'], $kpis['pending'], $kpis['confirmed'], $kpis['completed'], $kpis['cancelled'], $kpis['upcoming']]);
        $finance = $kpis['finance'];
        $this->assertEquals(3500.0, $finance['value']);        // 1000 + 2000 + 500 (cancelled excluded)
        $this->assertEquals(1300.0, $finance['collected']);    // 700 + 500 + (800 - 700) kept deposit
        $this->assertEquals(700.0, $finance['refunds']);
        $this->assertEquals(2300.0, $finance['outstanding']);  // 1000 + (2000 - 700)
    }

    public function test_booking_confirmation_is_private_and_track_needs_the_email(): void
    {
        $booking = $this->records['booking'];
        $booking->update(['contact_name' => 'Private Person', 'contact_email' => 'guest@example.test']);
        $ref = $booking->booking_ref;

        // A stranger with the reference only.
        $this->get(route('booking.confirmation', $ref))->assertRedirect(route('booking.track', ['ref' => $ref]));
        $this->get(route('booking.track', ['ref' => $ref]))->assertOk()->assertDontSee('Private Person')->assertDontSee($booking->check_in_date->format('d M Y'));
        $this->get(route('booking.track', ['ref' => $ref, 'email' => 'wrong@example.test']))->assertOk()->assertSee('No booking matches');

        // With the right email (any case), status is shown and the confirmation opens in this browser.
        $this->get(route('booking.track', ['ref' => strtolower($ref), 'email' => 'GUEST@example.test']))->assertOk()->assertSee($booking->check_in_date->format('d M Y'));
        $this->get(route('booking.confirmation', $ref))->assertOk()->assertSee('Private Person');

        // The guest's own account, and staff of the area, can open it; a customer who is not the guest cannot.
        $this->flushSession();
        $owner = User::factory()->create(['role' => 'user']);
        $booking->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->get(route('booking.confirmation', $ref))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('booking.confirmation', $ref))->assertRedirect();
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->areas()->attach($this->records['area']->id);
        $this->actingAs($staff)->get(route('booking.confirmation', $ref))->assertOk();
    }

    public function test_booking_references_are_random_and_never_repeat(): void
    {
        $area = $this->records['area'];
        $first = Booking::generateRef('AAA');
        Booking::factory()->create(['conservation_area_id' => $area->id, 'booking_ref' => $first]);
        $second = Booking::generateRef('AAA');

        $this->assertMatchesRegularExpression('/^AAA20300601[0-9A-F]{6}$/', $first);
        $this->assertMatchesRegularExpression('/^AAA20300601[0-9A-F]{6}$/', $second);
        $this->assertNotSame($first, $second);
        $this->assertStringStartsWith('BBB20300601', Booking::generateRef('BBB'));
    }

    public function test_public_json_endpoints_reveal_no_booking_details(): void
    {
        $acc = $this->records['accommodation_type'];
        $booking = $this->records['booking'];
        $booking->update(['contact_name' => 'Secret Guest', 'status' => 'confirmed']);

        $json = $this->getJson(route('booking.calendar', ['accommodation_type_id' => $acc->id, 'month' => $booking->check_in_date->format('Y-m'), 'num_adults' => 1]))
            ->getContent();
        $this->assertStringNotContainsString('Secret Guest', $json);
        $this->assertStringNotContainsString($booking->booking_ref, $json);
        $this->assertStringNotContainsString((string) $booking->contact_email, $json);
    }

    public function test_data_check_passes_on_clean_data_and_reports_problems(): void
    {
        // setUp's booking has a payment of 10 while marked unpaid: correct (partly paid).
        $this->records['user']->areas()->attach($this->records['area']->id);
        $this->artisan('data:check')->assertSuccessful()->expectsOutputToContain('All checks passed.');

        $booking = $this->records['booking'];
        $booking->update(['payment_status' => 'paid']); // not supported by its payment records
        $other = AccommodationType::factory()->create(); // another area
        $booking->update(['accommodation_type_id' => $other->id]);

        $this->artisan('data:check')->assertFailed()
            ->expectsOutputToContain('Payment status agrees with the payment records: 1')
            ->expectsOutputToContain("Accommodation belongs to the booking's area: 1");
    }
}

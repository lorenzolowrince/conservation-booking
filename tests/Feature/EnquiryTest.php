<?php

namespace Tests\Feature;

use App\Http\Controllers\EnquiryController;
use App\Mail\EnquiryReceivedMail;
use App\Mail\NewEnquiryAlertMail;
use App\Models\ActivityLog;
use App\Models\ConservationArea;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * "Plan Your Journey" / "Make an Enquiry" (docs/enquiries.md), the
 * Destinations and Services pages, and Admin > Enquiries.
 */
class EnquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['danum-valley' => 'Danum Valley', 'maliau-basin' => 'Maliau Basin', 'imbak-canyon' => 'Imbak Canyon', 'silam-coast' => 'Silam Coast'] as $slug => $name) {
            ConservationArea::factory()->create(['slug' => $slug, 'short_name' => $name, 'name' => "$name Conservation Area", 'code' => strtoupper(substr($slug, 0, 4)), 'is_active' => true]);
        }
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aisha Rahman',
            'email' => 'aisha@example.com',
            'phone' => '+60 12-345 6789',
            'nationality' => 'Malaysian',
            'destination' => 'Community-Based Tourism',
            'travel_date' => now()->addMonth()->toDateString(),
            'visitors' => 4,
            'type' => 'community',
            'message' => 'Two nights in March, please.',
        ], $overrides);
    }

    public function test_public_pages_show_the_new_sections_and_calls_to_action(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('Danum Valley')->assertSee('Plan your journey')->assertSee(route('enquiry.create'))
            ->assertSee(route('destinations.index'))
            ->assertSee('Silam Coast'); // an active area not among the destination cards

        $this->get(route('destinations.index'))->assertOk()->assertSee('Explore Our Destinations')->assertSee('Community-Based Tourism')->assertSee(route('areas.show', 'danum-valley'));
        $this->get(route('destinations.show', 'community-based-tourism'))->assertOk()->assertSee('Village life and crafts')->assertSee('Plan Your Journey');
        $this->get(route('services'))->assertOk()->assertSee('Our Services &amp; Capabilities', false)->assertSee('Transportation Services')->assertSee('Semporna')->assertSee('Contact Our Team');
        $this->get(route('about'))->assertOk()->assertSee('NeoGia at a Glance')->assertSee('wholly-owned company of Yayasan Sabah')->assertSee('Lahad Datu');
        $this->get(route('contact'))->assertOk()->assertSee('Kota Kinabalu')->assertSee('Tawau')->assertSee('+60 17-348 8435')->assertSee('reservations@borneorefugia.com.my')->assertSee('1127621-T')->assertSee(route('enquiry.create'));
        $this->get(route('areas.show', 'danum-valley'))->assertOk()->assertSee(route('enquiry.create', ['destination' => 'danum-valley']), false);
    }

    public function test_destination_stories_show_location_and_a_way_to_book(): void
    {
        $destinations = \App\Support\Destinations::all()->keyBy('key');

        // Areas that take bookings open the booking form; the others are enquiries.
        $this->assertSame(route('booking.create', ['area' => 'danum-valley']), $destinations['danum-valley']['book']);
        $this->assertNull($destinations['community-based-tourism']['book']);
        $this->assertSame('Across Sabah', $destinations['community-based-tourism']['location']);
        $this->assertCount(3, $destinations['community-based-tourism']['highlights']);

        $this->get(route('destinations.index'))->assertOk()
            ->assertSee('href="' . e(route('booking.create', ['area' => 'danum-valley'])) . '"', false)
            ->assertSee('Book a visit<span class="sr-only"> to Danum Valley</span>', false)
            ->assertSee('Across Sabah')
            ->assertSee('data-story-section', false);
    }

    public function test_every_active_area_is_a_destination_story(): void
    {
        $keys = \App\Support\Destinations::all()->pluck('key');
        $active = ConservationArea::active()->pluck('slug');

        // Listed areas keep their order, the other active areas follow, and places with no area come last.
        $this->assertSame(['danum-valley', 'maliau-basin', 'imbak-canyon'], $keys->take(3)->all());
        $this->assertSame('community-based-tourism', $keys->last());
        $this->assertEmpty($active->diff($keys), 'every active area should be a destination');

        $silam = \App\Support\Destinations::all()->firstWhere('key', 'silam-coast');
        $this->assertSame(route('areas.show', 'silam-coast'), $silam['href']);
        $this->assertSame('conservation_trip', $silam['enquiry']);

        $this->get(route('destinations.index'))->assertOk()
            ->assertSee('Discover more<span class="sr-only"> about '.e($silam['name']).'</span>', false)
            ->assertDontSee('More conservation areas');

        // An area switched off disappears from the stories.
        ConservationArea::where('slug', 'silam-coast')->update(['is_active' => false]);
        $this->assertNotContains('silam-coast', \App\Support\Destinations::all()->pluck('key'));
    }

    public function test_kawag_danum_is_no_longer_offered(): void
    {
        // Kawag Danum Rainforest Lodge is no longer operated by NeoGia.
        $this->assertNull(\App\Support\Destinations::all()->firstWhere('key', 'kawag-danum'));
        $this->assertArrayNotHasKey('kawag_reservation', config('site.enquiry_types'));
        foreach ([route('home'), route('destinations.index'), route('services'), route('enquiry.create')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Kawag');
        }
        // Old links land on the destinations list.
        $this->get('/destinations/kawag-danum')->assertRedirect('/destinations')->assertStatus(301);
    }

    public function test_destinations_with_an_area_have_no_page_of_their_own(): void
    {
        $this->get(route('destinations.show', 'danum-valley'))->assertNotFound();
        $this->get(route('destinations.show', 'nowhere'))->assertNotFound();
    }

    public function test_a_destination_whose_area_is_inactive_is_left_out(): void
    {
        ConservationArea::where('slug', 'maliau-basin')->update(['is_active' => false]);

        $this->get(route('destinations.index'))->assertOk()->assertDontSee(route('areas.show', 'maliau-basin'));
        $this->assertNotContains('Maliau Basin', EnquiryController::destinationOptions());
    }

    public function test_the_form_lists_every_field_and_is_preselected_from_the_button(): void
    {
        $this->get(route('enquiry.create', ['destination' => 'community-based-tourism']))->assertOk()
            ->assertSee('Full Name')->assertSee('Email Address')->assertSee('Contact Number')->assertSee('Nationality')
            ->assertSee('Preferred Destination')->assertSee('Preferred Travel Date')->assertSee('Number of Visitors')
            ->assertSee('Type of Enquiry')->assertSee('Additional Message')->assertSee('Submit Enquiry')
            ->assertSee('<option value="Community-Based Tourism" selected', false)
            ->assertSee('<option value="community" selected', false);

        // An area slug works too, and the type can be set directly.
        $this->get(route('enquiry.create', ['destination' => 'silam-coast', 'type' => 'transport']))->assertOk()
            ->assertSee('<option value="Silam Coast" selected', false)
            ->assertSee('<option value="transport" selected', false);
    }

    public function test_an_enquiry_is_stored_acknowledged_and_sent_to_the_team(): void
    {
        Mail::fake();
        config(['site.enquiry_notify' => ['reservations@example.com']]);
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'email' => 'boss@example.com']);
        User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'email' => 'gone@example.com', 'is_active' => false]);
        User::factory()->create(['role' => 'staff', 'email' => 'staff@example.com']);

        $this->post(route('enquiry.store'), $this->payload())
            ->assertRedirect(route('enquiry.sent'));

        $enquiry = Enquiry::sole();
        $this->assertMatchesRegularExpression('/^ENQ-\d{8}-0001$/', $enquiry->reference);
        $this->assertSame('new', $enquiry->status);
        $this->assertSame('Community-based tourism experience', $enquiry->type_label);
        $this->assertSame(4, $enquiry->visitors);

        Mail::assertSent(EnquiryReceivedMail::class, fn ($m) => $m->hasTo('aisha@example.com') && $m->enquiry->is($enquiry));
        // One alert per team member, each with the visitor as the reply-to.
        Mail::assertSent(NewEnquiryAlertMail::class, 2);
        foreach (['boss@example.com', 'reservations@example.com'] as $address) {
            Mail::assertSent(NewEnquiryAlertMail::class, fn ($m) => $m->hasTo($address) && count($m->to) === 1 && $m->hasReplyTo('aisha@example.com'));
        }
        Mail::assertNotSent(NewEnquiryAlertMail::class, fn ($m) => $m->hasTo('gone@example.com') || $m->hasTo('staff@example.com'));

        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_ENQUIRY_RECEIVED)->where('subject_id', $enquiry->id)->exists());
        $this->assertSame(3, ActivityLog::where('action', ActivityLog::ACTION_EMAIL_SENT)->where('subject_type', Enquiry::class)->count());

        $this->followingRedirects()->post(route('enquiry.store'), $this->payload(['email' => 'second@example.com']))
            ->assertOk()->assertSee('ENQ-')->assertSee('second@example.com');
        $this->assertStringEndsWith('-0002', Enquiry::latest('id')->value('reference'));

        // The emails render.
        config(['app.name' => 'Some App Name']);
        $received = new EnquiryReceivedMail($enquiry);
        $received->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
        $received->assertSeeInHtml('images/brand/borneo-refugia-mark.png', false);
        $received->assertSeeInHtml('background-color: #0e1c13', false); // the brand theme
        $received->assertDontSeeInHtml('Some App Name');
        $received->assertSeeInText($enquiry->reference);
        $received->assertDontSeeInText('Some App Name');
        $alert = new NewEnquiryAlertMail($enquiry);
        $alert->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
        $alert->assertSeeInHtml('background-color: #0e1c13', false); // logo and website colours
        $alert->assertSeeInHtml('images/brand/borneo-refugia-mark.png', false);
        $alert->assertDontSeeInHtml('Some App Name');
        $alert->assertDontSeeInText('Some App Name');
        $alert->assertSeeInHtml('Aisha Rahman');
    }

    public function test_the_thank_you_page_needs_a_sent_enquiry(): void
    {
        $this->get(route('enquiry.sent'))->assertRedirect(route('enquiry.create'));
    }

    public function test_invalid_enquiries_are_refused(): void
    {
        Mail::fake();
        $this->from(route('enquiry.create'))->post(route('enquiry.store'), $this->payload([
            'email' => 'not-an-email', 'phone' => 'call me', 'destination' => 'Atlantis', 'type' => 'other',
            'travel_date' => now()->subDay()->toDateString(), 'visitors' => 0, 'name' => '', 'nationality' => '',
        ]))->assertRedirect(route('enquiry.create'))
            ->assertSessionHasErrors(['email', 'phone', 'destination', 'type', 'travel_date', 'visitors', 'name', 'nationality']);

        $this->assertSame(0, Enquiry::count());
        Mail::assertNothingSent();
    }

    public function test_the_honeypot_stores_and_sends_nothing(): void
    {
        Mail::fake();
        $this->post(route('enquiry.store'), $this->payload(['website' => 'http://spam.example']))->assertRedirect(route('enquiry.sent'));

        $this->assertSame(0, Enquiry::count());
        Mail::assertNothingSent();
    }

    public function test_a_mail_server_failure_does_not_lose_the_enquiry(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->post(route('enquiry.store'), $this->payload())->assertRedirect(route('enquiry.sent'));

        $this->assertSame(1, Enquiry::count());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_EMAIL_FAILED)->exists());
    }

    public function test_an_address_the_mail_server_rejects_does_not_stop_the_other_alerts(): void
    {
        config(['site.enquiry_notify' => ['nobody@example.com', 'reservations@example.com']]);
        $sentTo = [];
        Mail::shouldReceive('to')->andReturnUsing(function ($to) use (&$sentTo) {
            $pending = \Mockery::mock();
            $pending->shouldReceive('send')->andReturnUsing(function () use ($to, &$sentTo) {
                if ($to === ['nobody@example.com']) {
                    throw new \Symfony\Component\Mailer\Exception\UnexpectedResponseException('550 No Such User Here', 550);
                }
                $sentTo[] = $to[0];
            });
            $pending->shouldNotReceive('queue'); // a permanent rejection is not retried

            return $pending;
        });

        $this->post(route('enquiry.store'), $this->payload())->assertRedirect(route('enquiry.sent'));

        $this->assertSame(['aisha@example.com', 'reservations@example.com'], $sentTo);
        $this->assertSame(2, ActivityLog::where('action', ActivityLog::ACTION_EMAIL_SENT)->count());
        $this->assertStringContainsString('nobody@example.com', ActivityLog::where('action', ActivityLog::ACTION_EMAIL_FAILED)->sole()->description);
    }

    public function test_staff_handle_enquiries_and_changes_are_audited(): void
    {
        $enquiry = Enquiry::create($this->payload(['reference' => 'ENQ-20300101-0001', 'status' => 'new']));
        $staff = User::factory()->create(['role' => 'staff']);
        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->actingAs($staff)->get(route('admin.enquiries.index'))->assertOk()->assertSee('ENQ-20300101-0001');
        $this->actingAs($staff)->get(route('admin.enquiries.show', $enquiry))->assertOk()->assertSee('Two nights in March');

        $this->actingAs($staff)->patch(route('admin.enquiries.update', $enquiry), ['status' => 'in_progress', 'staff_note' => 'Quoted by email.'])
            ->assertRedirect();
        $enquiry->refresh();
        $this->assertSame('in_progress', $enquiry->status);
        $this->assertSame($staff->id, $enquiry->handled_by);
        $log = ActivityLog::where('action', ActivityLog::ACTION_ENQUIRY_UPDATED)->sole();
        $this->assertSame(['from' => 'new', 'to' => 'in_progress'], $log->changes['status']);

        // Closed enquiries leave the default (open) list but stay under "All".
        $enquiry->update(['status' => 'closed']);
        $this->actingAs($staff)->get(route('admin.enquiries.index'))->assertDontSee('ENQ-20300101-0001');
        $this->actingAs($staff)->get(route('admin.enquiries.index', ['status' => 'all']))->assertSee('ENQ-20300101-0001');

        // Viewers read only; only Super Admins delete (enquiries.delete is not given to other roles).
        $this->actingAs($viewer)->get(route('admin.enquiries.show', $enquiry))->assertOk();
        $this->actingAs($viewer)->patch(route('admin.enquiries.update', $enquiry), ['status' => 'new'])->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.enquiries.destroy', $enquiry))->assertForbidden();

        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($super)->delete(route('admin.enquiries.destroy', $enquiry))->assertRedirect(route('admin.enquiries.index'));
        $this->assertSame(0, Enquiry::count());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_ENQUIRY_DELETED)->exists());
    }

    public function test_customers_cannot_open_admin_enquiries(): void
    {
        $enquiry = Enquiry::create($this->payload(['reference' => 'ENQ-20300101-0001', 'status' => 'new']));
        $customer = User::factory()->create(['role' => 'user']);

        $this->get(route('admin.enquiries.index'))->assertRedirect(route('login'));
        $this->actingAs($customer)->get(route('admin.enquiries.show', $enquiry))->assertForbidden();
    }
}

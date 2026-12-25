<?php

namespace Tests\Feature;

use App\Mail\GrievanceComplainantMail;
use App\Mail\GrievanceStaffMail;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Grievance;
use App\Models\GrievanceUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Grievance & Complaints (docs/grievances.md): the public form and Admin > Grievance / Complaints. */
class GrievanceTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $danum;

    private ConservationArea $maliau;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Storage::fake('local');
        $this->danum = ConservationArea::factory()->create(['code' => 'DVCA', 'slug' => 'danum-valley', 'name' => 'Danum Valley Conservation Area', 'short_name' => 'Danum Valley', 'is_active' => true]);
        $this->maliau = ConservationArea::factory()->create(['code' => 'MBCA', 'slug' => 'maliau-basin', 'name' => 'Maliau Basin Conservation Area', 'short_name' => 'Maliau Basin', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aisha Rahman',
            'email' => 'aisha@example.com',
            'phone' => '+60 12-345 6789',
            'category' => 'accommodation',
            'area' => (string) $this->danum->id,
            'booking_ref' => '',
            'visit_date' => '2026-12-01',
            'subject' => 'Room not cleaned on arrival',
            'description' => 'Our chalet had not been cleaned when we arrived at 3pm, and nobody came until 7pm.',
            'expected_resolution' => 'A partial refund.',
            'declaration' => '1',
        ], $overrides);
    }

    private function png(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    private function pdf(string $name = 'receipt.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function user(string $role, ?ConservationArea $area = null, bool $allAreas = false): User
    {
        $user = User::factory()->create(['role' => $role, 'all_areas' => $allAreas]);
        if ($area) {
            $user->areas()->attach($area->id);
        }

        return $user;
    }

    private function grievance(array $attrs = []): Grievance
    {
        return Grievance::create(array_merge([
            'reference' => Grievance::nextReference(), 'name' => 'Aisha Rahman', 'email' => 'aisha@example.com',
            'phone' => '0123456789', 'category' => 'service', 'conservation_area_id' => $this->danum->id,
            'subject' => 'Rude guide', 'description' => 'The guide was rude to our group.', 'status' => 'submitted', 'priority' => 'normal',
        ], $attrs));
    }

    // ---- public form ------------------------------------------------------------

    public function test_the_form_shows_every_field_the_areas_and_the_privacy_link(): void
    {
        $this->get(route('grievance.create'))->assertOk()
            ->assertSee('We value your feedback and are committed to continuously improving our services.')
            ->assertSee('Full Name')->assertSee('Email Address')->assertSee('Contact Number')
            ->assertSee('Complaint Category')->assertSee('Conservation Area / Destination')->assertSee('Booking Reference Number')
            ->assertSee('Visit Date')->assertSee('Complaint Subject')->assertSee('Detailed Complaint Description')->assertSee('Expected Resolution')
            ->assertSee('Supporting Documents')->assertSee('Website / Online Booking Issues')->assertSee('Danum Valley Conservation Area')
            ->assertSee('Maliau Basin Conservation Area')->assertSee('Not specific to a conservation area')
            ->assertSee('I confirm that the information provided is accurate and complete to the best of my knowledge.')
            ->assertSee(route('privacy'));

        $this->get(route('privacy'))->assertOk()->assertSee('Personal Data Protection Act 2010');
        $this->get(route('home'))->assertOk()->assertSee(route('grievance.create'));
    }

    public function test_a_complaint_is_registered_acknowledged_and_sent_to_the_team(): void
    {
        Mail::fake();
        config(['site.grievance_notify' => ['complaints@example.com']]);
        User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'email' => 'boss@example.com']);
        $danumAdmin = $this->user('admin', $this->danum);
        $maliauAdmin = $this->user('admin', $this->maliau);
        $staff = $this->user('staff', $this->danum);

        $this->post(route('grievance.store'), $this->payload(['attachments' => [$this->png(), $this->pdf()]]))
            ->assertRedirect(route('grievance.submitted'));

        $g = Grievance::sole();
        $this->assertSame('GRV-2026-000001', $g->reference);
        $this->assertSame('submitted', $g->status);
        $this->assertSame($this->danum->id, $g->conservation_area_id);
        $this->assertSame('A partial refund.', $g->expected_resolution);
        $this->assertSame('2026-12-01', $g->visit_date->toDateString());
        $this->assertNotNull($g->created_at);

        // Attachments: private disk, original names kept for display, real type checked.
        $this->assertSame(['photo.png', 'receipt.pdf'], $g->attachments->pluck('original_name')->all());
        $this->assertSame(['image/png', 'application/pdf'], $g->attachments->pluck('mime')->all());
        foreach ($g->attachments as $a) {
            Storage::disk('local')->assertExists("grievances/{$g->reference}/{$a->stored_name}");
        }

        Mail::assertSent(GrievanceComplainantMail::class, fn ($m) => $m->hasTo('aisha@example.com') && $m->kind === 'received');
        foreach (['boss@example.com', $danumAdmin->email, 'complaints@example.com'] as $address) {
            Mail::assertSent(GrievanceStaffMail::class, fn ($m) => $m->hasTo($address) && $m->kind === 'new');
        }
        Mail::assertNotSent(GrievanceStaffMail::class, fn ($m) => $m->hasTo($maliauAdmin->email) || $m->hasTo($staff->email));
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_GRIEVANCE_RECEIVED)->where('subject_id', $g->id)->exists());
        $this->assertSame(4, ActivityLog::where('action', ActivityLog::ACTION_EMAIL_SENT)->where('subject_type', Grievance::class)->count());

        $this->followingRedirects()->post(route('grievance.store'), $this->payload(['email' => 'second@example.com']))
            ->assertOk()->assertSee('GRV-2026-000002')
            ->assertSee('Your complaint has been successfully submitted and registered.')
            ->assertSee('Please retain your complaint reference number for future enquiries.');

        // The emails render, and the acknowledgement has no internal detail.
        // Borneo Refugia Adventure name, logo and colours on every email to the complainant.
        config(['app.name' => 'Some App Name']);
        foreach (['received', 'status', 'resolved'] as $kind) {
            $mail = new GrievanceComplainantMail($g, $kind, 'Our reply.');
            $mail->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
            $mail->assertSeeInHtml('images/brand/borneo-refugia-mark.png', false);
            $mail->assertSeeInHtml('background-color: #0e1c13', false);
            $mail->assertDontSeeInHtml('Some App Name');
            $mail->assertSeeInText($g->reference);
            $mail->assertDontSeeInText('Some App Name');
        }
        $ack = (new GrievanceComplainantMail($g, 'received'))->render();
        $this->assertStringContainsString('GRV-2026-000001', $ack);
        $this->assertStringContainsString('Room not cleaned on arrival', $ack);
        foreach (['new', 'assigned'] as $kind) {
            $alert = new GrievanceStaffMail($g, $kind);
            $alert->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
            $alert->assertSeeInHtml('background-color: #0e1c13', false); // logo and website colours
            $alert->assertSeeInHtml('images/brand/borneo-refugia-mark.png', false);
            $alert->assertDontSeeInHtml('Some App Name');
            $alert->assertDontSeeInText('Some App Name');
            $alert->assertSeeInHtml('GRV-2026-000001');
        }
    }

    public function test_references_are_unique_and_numbered_per_year(): void
    {
        $this->grievance(['reference' => 'GRV-2026-000041']);
        $this->assertSame('GRV-2026-000042', Grievance::nextReference());

        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->assertSame('GRV-2027-000001', Grievance::nextReference());

        // The database refuses a duplicate reference.
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $this->grievance(['reference' => 'GRV-2026-000041']);
    }

    public function test_a_reference_taken_at_the_same_moment_is_retried(): void
    {
        Mail::fake();
        // Another complaint (another request) already holds GRV-2026-000001, and
        // this one is first given that same number, as if both read it at once.
        $this->grievance(['reference' => 'GRV-2026-000001']);
        $clashed = false;
        Grievance::creating(function (Grievance $g) use (&$clashed) {
            if (! $clashed && $g->email === 'aisha@example.com' && $g->subject === 'Room not cleaned on arrival') {
                $clashed = true;
                $g->reference = 'GRV-2026-000001';
            }
        });

        $this->post(route('grievance.store'), $this->payload())->assertRedirect(route('grievance.submitted'));

        $this->assertTrue($clashed);
        $this->assertSame(['GRV-2026-000001', 'GRV-2026-000002'], Grievance::orderBy('id')->pluck('reference')->all());
    }

    public function test_invalid_submissions_are_refused(): void
    {
        $this->post(route('grievance.store'), [])->assertSessionHasErrors(['name', 'email', 'phone', 'category', 'area', 'subject', 'description', 'declaration']);

        $this->post(route('grievance.store'), $this->payload([
            'email' => 'not-an-email', 'phone' => 'call me', 'category' => 'bogus', 'area' => '9999',
            'description' => 'Too short', 'declaration' => '',
        ]))->assertSessionHasErrors(['email', 'phone', 'category', 'area', 'description', 'declaration']);

        $this->assertSame(0, Grievance::count());
    }

    public function test_invalid_attachments_are_refused(): void
    {
        // A script renamed to .png: the content decides, not the name.
        $fake = UploadedFile::fake()->createWithContent('photo.png', '<?php echo "hi";');
        $this->post(route('grievance.store'), $this->payload(['attachments' => [$fake]]))->assertSessionHasErrors('attachments.0');

        $exe = UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream');
        $this->post(route('grievance.store'), $this->payload(['attachments' => [$exe]]))->assertSessionHasErrors('attachments.0');

        $big = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');
        $this->post(route('grievance.store'), $this->payload(['attachments' => [$big]]))->assertSessionHasErrors('attachments.0');

        $many = array_map(fn ($i) => $this->png("p$i.png"), range(1, 6));
        $this->post(route('grievance.store'), $this->payload(['attachments' => $many]))->assertSessionHasErrors('attachments');

        $this->assertSame(0, Grievance::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_booking_reference_is_checked_and_linked(): void
    {
        Mail::fake();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $this->danum->id]);
        $booking = Booking::factory()->create(['conservation_area_id' => $this->danum->id, 'accommodation_type_id' => $acc->id, 'package_id' => null, 'booking_ref' => 'DVCA20261201A1B2C3']);

        $this->post(route('grievance.store'), $this->payload(['booking_ref' => 'NOPE123']))->assertSessionHasErrors('booking_ref');
        $this->assertSame(0, Grievance::count());

        // Typed in lower case with spaces: still found.
        $this->post(route('grievance.store'), $this->payload(['booking_ref' => ' dvca20261201a1b2c3 ']))->assertRedirect(route('grievance.submitted'));
        $g = Grievance::sole();
        $this->assertSame($booking->id, $g->booking_id);
        $this->assertSame('DVCA20261201A1B2C3', $g->booking_ref);

        $admin = $this->user('admin', $this->danum);
        $this->actingAs($admin)->get(route('admin.grievances.show', $g))->assertOk()->assertSee(route('admin.bookings.show', $booking));
    }

    public function test_a_complaint_need_not_be_about_an_area(): void
    {
        Mail::fake();
        $this->post(route('grievance.store'), $this->payload(['area' => 'none', 'category' => 'website']))->assertRedirect(route('grievance.submitted'));
        $this->assertNull(Grievance::sole()->conservation_area_id);
    }

    public function test_the_honeypot_stores_and_sends_nothing(): void
    {
        Mail::fake();
        $this->post(route('grievance.store'), $this->payload(['website' => 'spam']))->assertRedirect(route('grievance.submitted'));
        $this->assertSame(0, Grievance::count());
        Mail::assertNothingSent();
    }

    public function test_an_email_failure_does_not_lose_the_complaint(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->post(route('grievance.store'), $this->payload())->assertRedirect(route('grievance.submitted'));

        $this->assertSame(1, Grievance::count());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_EMAIL_FAILED)->where('subject_type', Grievance::class)->exists());
    }

    // ---- admin workflow ---------------------------------------------------------

    public function test_the_full_workflow_assign_remark_status_and_resolve(): void
    {
        Mail::fake();
        $this->post(route('grievance.store'), $this->payload(['attachments' => [$this->png()]]));
        $g = Grievance::sole();
        $admin = $this->user('admin', $this->danum);
        $officer = $this->user('staff', $this->danum);
        $outsider = $this->user('staff', $this->maliau);

        // Administrator views the complaint and its attachment.
        $this->actingAs($admin)->get(route('admin.grievances.index'))->assertOk()->assertSee('GRV-2026-000001')->assertSee('Room not cleaned on arrival');
        $this->actingAs($admin)->get(route('admin.grievances.show', $g))->assertOk()
            ->assertSee('Our chalet had not been cleaned')->assertSee('A partial refund.')->assertSee('photo.png')->assertSee('+60 12-345 6789');
        $this->actingAs($admin)->get(route('admin.grievances.attachment', [$g, $g->attachments->first()]))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        // Someone without the area cannot be assigned.
        $this->actingAs($admin)->post(route('admin.grievances.assign', $g), ['assigned_to' => $outsider->id, 'area' => (string) $this->danum->id, 'priority' => 'high'])
            ->assertSessionHasErrors('assigned_to');

        // Assign the officer; they are emailed.
        $this->actingAs($admin)->post(route('admin.grievances.assign', $g), [
            'assigned_to' => $officer->id, 'assigned_department' => 'DVCA Operations', 'area' => (string) $this->danum->id,
            'priority' => 'high', 'remark' => 'Please check with housekeeping.',
        ])->assertRedirect();
        $g->refresh();
        $this->assertSame($officer->id, $g->assigned_to);
        $this->assertSame('DVCA Operations', $g->assigned_department);
        $this->assertSame('high', $g->priority);
        $this->assertSame($admin->id, $g->assigned_by);
        $this->assertNotNull($g->assigned_at);
        Mail::assertSent(GrievanceStaffMail::class, fn ($m) => $m->hasTo($officer->email) && $m->kind === 'assigned');

        // The officer sees it under "Assigned to me", adds remarks and moves it along.
        $this->actingAs($officer)->get(route('admin.grievances.index', ['assigned' => 'me']))->assertOk()->assertSee('GRV-2026-000001');
        $this->actingAs($officer)->post(route('admin.grievances.remark', $g), ['kind' => 'finding', 'body' => 'Housekeeping roster was short that day.'])->assertRedirect();
        $this->actingAs($officer)->patch(route('admin.grievances.status', $g), ['status' => 'in_progress', 'message' => 'We are looking into this.', 'notify' => '1'])->assertRedirect();
        $this->assertSame('in_progress', $g->refresh()->status);
        Mail::assertSent(GrievanceComplainantMail::class, fn ($m) => $m->kind === 'status' && $m->response === 'We are looking into this.');

        // Officers cannot resolve or close; the administrator can.
        $this->actingAs($officer)->patch(route('admin.grievances.status', $g), ['status' => 'closed'])->assertForbidden();
        $this->actingAs($officer)->post(route('admin.grievances.resolve', $g), ['resolution_summary' => 'x', 'action_taken' => 'y', 'final_response' => 'z'])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.grievances.resolve', $g), [])->assertSessionHasErrors(['resolution_summary', 'action_taken', 'final_response']);
        $this->actingAs($admin)->post(route('admin.grievances.resolve', $g), [
            'resolution_summary' => 'Cleaning delay confirmed.', 'action_taken' => 'Roster changed; 20% refund approved.',
            'final_response' => 'We apologise. A 20% refund has been made to your card.',
        ])->assertRedirect();
        $g->refresh();
        $this->assertSame('resolved', $g->status);
        $this->assertSame($admin->id, $g->resolved_by);
        $this->assertSame('Roster changed; 20% refund approved.', $g->action_taken);
        Mail::assertSent(GrievanceComplainantMail::class, fn ($m) => $m->kind === 'resolved' && str_contains($m->render(), 'A 20% refund has been made'));

        $this->actingAs($admin)->patch(route('admin.grievances.status', $g), ['status' => 'closed', 'notify' => '0'])->assertRedirect();
        $g->refresh();
        $this->assertSame('closed', $g->status);
        $this->assertNotNull($g->closed_at);

        // Status history: who and when, for every change.
        $history = $g->updates()->where('type', GrievanceUpdate::STATUS)->orderBy('id')->get();
        $this->assertSame(['submitted', 'in_progress', 'resolved', 'closed'], $history->pluck('to_value')->all());
        $this->assertSame([null, $officer->id, $admin->id, $admin->id], $history->pluck('user_id')->all());
        $this->assertTrue($history->every(fn ($u) => $u->created_at !== null));
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_GRIEVANCE_RESOLVED)->exists());

        // Internal remarks are never sent to the complainant.
        Mail::assertNotSent(GrievanceComplainantMail::class, fn ($m) => str_contains($m->render(), 'Housekeeping roster') || str_contains($m->render(), 'check with housekeeping'));
    }

    public function test_officers_only_see_complaints_of_their_areas(): void
    {
        $danum = $this->grievance(['subject' => 'Danum complaint']);
        $maliau = $this->grievance(['subject' => 'Maliau complaint', 'conservation_area_id' => $this->maliau->id]);
        $general = $this->grievance(['subject' => 'Website complaint', 'conservation_area_id' => null, 'category' => 'website']);

        $staff = $this->user('staff', $this->danum);
        $this->actingAs($staff)->get(route('admin.grievances.index'))->assertOk()
            ->assertSee('Danum complaint')->assertDontSee('Maliau complaint')->assertDontSee('Website complaint');
        $this->actingAs($staff)->get(route('admin.grievances.show', $maliau))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.grievances.show', $general))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.grievances.remark', $maliau), ['kind' => 'note', 'body' => 'x'])->assertForbidden();

        // "All areas" includes complaints not tied to an area.
        $all = $this->user('admin', allAreas: true);
        $this->actingAs($all)->get(route('admin.grievances.index'))->assertSee('Danum complaint')->assertSee('Maliau complaint')->assertSee('Website complaint');
        $this->actingAs($all)->get(route('admin.grievances.show', $general))->assertOk();

        // Filter by area.
        $this->actingAs($all)->get(route('admin.grievances.index', ['area' => $this->maliau->id]))
            ->assertSee('Maliau complaint')->assertDontSee('Danum complaint');

        // An administrator cannot move a complaint into an area they do not manage.
        $danumAdmin = $this->user('admin', $this->danum);
        $this->actingAs($danumAdmin)->post(route('admin.grievances.assign', $danum), ['area' => (string) $this->maliau->id, 'priority' => 'normal'])->assertForbidden();
        $this->assertSame($this->danum->id, $danum->refresh()->conservation_area_id);
    }

    public function test_viewers_read_only_and_customers_are_refused(): void
    {
        $g = $this->grievance();
        $viewer = $this->user('viewer', $this->danum);
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($viewer)->get(route('admin.grievances.show', $g))->assertOk()->assertDontSee('Add an internal remark');
        $this->actingAs($viewer)->patch(route('admin.grievances.status', $g), ['status' => 'under_review'])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.grievances.remark', $g), ['kind' => 'note', 'body' => 'x'])->assertForbidden();

        $this->actingAs($customer)->get(route('admin.grievances.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.grievances.show', $g))->assertRedirect(route('login'));
    }

    public function test_list_search_filters_sorting_and_summary(): void
    {
        $this->grievance(['name' => 'Zara Lee', 'category' => 'payment', 'status' => 'resolved']);
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->grievance(['name' => 'Ben Tan', 'category' => 'service', 'status' => 'under_review']);
        Carbon::setTestNow('2026-12-14 10:00:00');
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $page = $this->actingAs($super)->get(route('admin.grievances.index'))->assertOk();
        $page->assertSee('Total Complaints')->assertSee('Pending')->assertSee('Resolved');

        $this->actingAs($super)->get(route('admin.grievances.index', ['q' => 'zara']))->assertSee('Zara Lee')->assertDontSee('Ben Tan');
        $this->actingAs($super)->get(route('admin.grievances.index', ['q' => 'GRV-2026-000002']))->assertSee('Ben Tan')->assertDontSee('Zara Lee');
        $this->actingAs($super)->get(route('admin.grievances.index', ['category' => 'payment']))->assertSee('Zara Lee')->assertDontSee('Ben Tan');
        $this->actingAs($super)->get(route('admin.grievances.index', ['status' => 'pending']))->assertSee('Ben Tan')->assertDontSee('Zara Lee');
        $this->actingAs($super)->get(route('admin.grievances.index', ['from' => '2026-12-12']))->assertSee('Zara Lee')->assertDontSee('Ben Tan');
        $this->actingAs($super)->get(route('admin.grievances.index', ['sort' => 'name', 'dir' => 'asc']))->assertSeeInOrder(['Ben Tan', 'Zara Lee']);
        $this->actingAs($super)->get(route('admin.grievances.index', ['sort' => 'name', 'dir' => 'desc']))->assertSeeInOrder(['Zara Lee', 'Ben Tan']);
    }

    public function test_complaints_cannot_be_deleted(): void
    {
        $g = $this->grievance();
        $this->expectException(\LogicException::class);
        $g->delete();
    }

    public function test_resolved_and_closed_complaints_are_reopened_only_by_managers(): void
    {
        $g = $this->grievance(['status' => 'resolved']);
        $staff = $this->user('staff', $this->danum);
        $admin = $this->user('admin', $this->danum);

        $this->actingAs($staff)->patch(route('admin.grievances.status', $g), ['status' => 'in_progress'])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.grievances.status', $g), ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $g->refresh()->status);

        // Resolved only through the resolution form.
        $this->actingAs($admin)->patch(route('admin.grievances.status', $g), ['status' => 'resolved'])->assertSessionHasErrors('status');
    }
}

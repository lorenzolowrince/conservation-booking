<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use App\Models\DestinationPhoto;
use App\Models\User;
use App\Support\Destinations;
use App\Support\ResponsiveImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin > Destination Photos: the photo of a destination that is not a conservation area. */
class DestinationPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'community-based-tourism';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function admin(bool $allAreas = true): User
    {
        $user = User::factory()->create(['role' => 'admin', 'all_areas' => $allAreas]);
        if (! $allAreas) {
            $user->areas()->attach(ConservationArea::factory()->create()->id);
        }

        return $user;
    }

    private function photo(int $w = 2000, int $h = 1300): UploadedFile
    {
        return UploadedFile::fake()->image('village.jpg', $w, $h);
    }

    public function test_an_upload_replaces_the_plain_panel_everywhere(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.destination-photos.index'))->assertOk()
            ->assertSee('Community-Based Tourism')->assertSee('No photo yet');

        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), [
            'photo' => $this->photo(), 'credit' => 'Photo: Hello Sabah',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $record = DestinationPhoto::sole();
        foreach (ResponsiveImage::WIDTHS as $w) {
            Storage::disk('public')->assertExists("{$record->image_key}-{$w}.webp");
        }

        $story = Destinations::all()->firstWhere('key', self::KEY);
        $this->assertStringEndsWith('-1280.webp', $story['image']['url']);
        $this->assertSame('Photo: Hello Sabah', $story['image']['credit']);

        $this->get(route('destinations.show', self::KEY))->assertOk()
            ->assertSee(ResponsiveImage::url($record->image_key), false)->assertSee('Photo: Hello Sabah');
        $this->get(route('destinations.index'))->assertOk()->assertSee(ResponsiveImage::url($record->image_key), false);
    }

    public function test_replacing_deletes_the_old_files_and_the_credit_can_change_alone(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), ['photo' => $this->photo()]);
        $old = DestinationPhoto::sole()->image_key;

        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), ['photo' => $this->photo()]);
        $new = DestinationPhoto::sole()->image_key;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing("{$old}-1280.webp");

        // No new file: only the credit changes.
        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), ['credit' => 'Photo: Village co-op'])
            ->assertSessionHasNoErrors();
        $this->assertSame($new, DestinationPhoto::sole()->image_key);
        $this->assertSame('Photo: Village co-op', DestinationPhoto::sole()->credit);
    }

    public function test_removing_brings_back_the_plain_panel(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), ['photo' => $this->photo()]);
        $key = DestinationPhoto::sole()->image_key;

        $this->actingAs($admin)->delete(route('admin.destination-photos.destroy', self::KEY))->assertRedirect();

        $this->assertSame(0, DestinationPhoto::count());
        Storage::disk('public')->assertMissing("{$key}-1280.webp");
        $this->assertNull(Destinations::all()->firstWhere('key', self::KEY)['image']);
    }

    public function test_small_photos_and_unknown_destinations_are_refused(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), ['photo' => $this->photo(800, 600)])
            ->assertSessionHasErrors('photo');
        $this->actingAs($admin)->post(route('admin.destination-photos.update', self::KEY), [])
            ->assertSessionHasErrors('photo');

        // Conservation areas keep their photos on their own page.
        $this->actingAs($admin)->post(route('admin.destination-photos.update', 'danum-valley'), ['photo' => $this->photo()])->assertNotFound();
        $this->actingAs($admin)->post(route('admin.destination-photos.update', 'nowhere'), ['photo' => $this->photo()])->assertNotFound();
        $this->assertSame(0, DestinationPhoto::count());
    }

    public function test_changing_it_needs_all_areas(): void
    {
        $areaAdmin = $this->admin(allAreas: false);

        // They can see the page but not change the photo.
        $this->actingAs($areaAdmin)->get(route('admin.destination-photos.index'))->assertOk()->assertSee('not change them');
        $this->actingAs($areaAdmin)->post(route('admin.destination-photos.update', self::KEY), ['photo' => $this->photo()])->assertForbidden();
        $this->actingAs($areaAdmin)->delete(route('admin.destination-photos.destroy', self::KEY))->assertForbidden();

        // Customers never reach it.
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.destination-photos.index'))->assertStatus(403);
    }
}

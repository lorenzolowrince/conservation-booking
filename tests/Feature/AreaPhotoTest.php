<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use App\Models\User;
use App\Support\ResponsiveImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AreaPhotoTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->area = ConservationArea::create([
            'code' => 'DVCA', 'name' => 'Danum Valley Conservation Area', 'short_name' => 'Danum Valley',
            'slug' => 'danum-valley', 'description' => 'Rainforest.', 'location' => 'Lahad Datu, Sabah',
            'difficulty_level' => 'moderate', 'is_active' => true, 'sort_order' => 1,
            'cover_image' => 'areas/dvca.jpg',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'all_areas' => true]);
    }

    private function photo(int $w = 2000, int $h = 1200): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', $w, $h);
    }

    public function test_cover_upload_creates_webp_sizes_and_is_served(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo()])
            ->assertSessionHasNoErrors();

        $key = $this->area->fresh()->cover_image;
        $this->assertTrue(ResponsiveImage::isKey($key));
        foreach (ResponsiveImage::WIDTHS as $w) {
            Storage::disk('public')->assertExists("{$key}-{$w}.webp");
        }

        [$width] = getimagesizefromstring(Storage::disk('public')->get("{$key}-640.webp"));
        $this->assertSame(640, $width);

        $area = $this->area->fresh();
        $this->assertStringEndsWith('-1280.webp', $area->cover_image_url);
        $this->assertStringContainsString('1920w', $area->cover_image_srcset);

        $this->get(route('areas.show', 'danum-valley'))->assertOk()->assertSee($key.'-1280.webp', false);
    }

    public function test_replacing_cover_deletes_old_files(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo()]);
        $old = $this->area->fresh()->cover_image;

        $this->actingAs($admin)->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo()]);

        Storage::disk('public')->assertMissing("{$old}-1280.webp");
        $this->assertNotSame($old, $this->area->fresh()->cover_image);
    }

    public function test_small_photos_are_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo(800, 600)])
            ->assertSessionHasErrors('cover');

        $this->assertSame('areas/dvca.jpg', $this->area->fresh()->cover_image);
    }

    public function test_staff_cannot_upload(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($staff)
            ->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo()])
            ->assertForbidden();
    }

    public function test_gallery_add_reorder_describe_and_remove(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.areas.gallery.store', $this->area), [
            'photos' => [$this->photo(), $this->photo(1600, 2000)],
            'alt' => 'Canopy at dawn',
        ])->assertSessionHasNoErrors();

        $gallery = $this->area->fresh()->gallery;
        $this->assertCount(2, $gallery);
        $this->assertSame('Canopy at dawn', $gallery[0]['alt']);
        $this->assertSame([1600, 2000], [$gallery[1]['width'], $gallery[1]['height']]);
        [$first, $second] = [$gallery[0]['key'], $gallery[1]['key']];

        $this->actingAs($admin)->patch(route('admin.areas.gallery.update', $this->area), [
            'photos' => [['key' => $second, 'alt' => 'Waterfall'], ['key' => $first, 'alt' => 'Canopy']],
        ])->assertSessionHasNoErrors();

        $gallery = $this->area->fresh()->gallery;
        $this->assertSame([$second, $first], $gallery->pluck('key')->all());
        $this->assertSame('Waterfall', $gallery[0]['alt']);

        $this->actingAs($admin)->delete(route('admin.areas.gallery.destroy', $this->area), ['key' => $second])
            ->assertSessionHasNoErrors();

        $this->assertSame([$first], $this->area->fresh()->gallery->pluck('key')->all());
        Storage::disk('public')->assertMissing("{$second}-640.webp");
    }

    public function test_edit_page_renders_photo_section(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.areas.edit', $this->area))
            ->assertOk()
            ->assertSee('Cover photo')
            ->assertSee('Gallery');
    }

    public function test_default_photo_and_credit_are_used_until_one_is_uploaded(): void
    {
        $area = $this->area->fresh();
        $this->assertStringEndsWith('images/areas/danum-canopy-1280.webp', $area->cover_image_url);
        $this->assertSame('Gido', $area->cover_credit['author']);

        $this->get(route('areas.show', 'danum-valley'))->assertOk()->assertSee('danum-canopy-1280.webp', false)->assertSee('CC BY 2.0');
        $this->get(route('credits'))->assertOk()->assertSee('Gido')->assertSee('Christopher Michel');

        // An uploaded photo replaces the default, and needs no credit.
        $this->actingAs($this->admin())->post(route('admin.areas.cover.update', $this->area), ['cover' => $this->photo()]);
        $area = $this->area->fresh();
        $this->assertStringContainsString('/storage/areas/dvca/', $area->cover_image_url);
        $this->assertNull($area->cover_credit);
    }
}

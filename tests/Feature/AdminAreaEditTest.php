<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAreaEditTest extends TestCase
{
    use RefreshDatabase;

    private function payload(ConservationArea $area, array $overrides = []): array
    {
        return array_merge([
            'name' => $area->name,
            'short_name' => $area->short_name,
            'description' => 'A description',
            'location' => 'Lahad Datu',
            'difficulty_level' => 'moderate',
            'is_active' => 1,
        ], $overrides);
    }

    public function test_admin_can_edit_the_short_name_but_not_the_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $area = ConservationArea::factory()->create(['code' => 'DVCA', 'short_name' => 'Danum']);

        $this->actingAs($admin)->get(route('admin.areas.edit', $area))
            ->assertOk()->assertSee('name="short_name"', false)->assertSee('value="Danum"', false);

        $this->actingAs($admin)->patch(route('admin.areas.update', $area), $this->payload($area, [
            'short_name' => 'Danum Valley',
            'code' => 'HACK',
        ]))->assertRedirect(route('admin.areas.show', $area));

        $area->refresh();
        $this->assertSame('Danum Valley', $area->short_name);
        $this->assertSame('DVCA', $area->code);
    }

    public function test_short_name_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $area = ConservationArea::factory()->create(['short_name' => 'Danum']);

        $this->actingAs($admin)->patch(route('admin.areas.update', $area), $this->payload($area, ['short_name' => '']))
            ->assertSessionHasErrors('short_name');
        $this->assertSame('Danum', $area->fresh()->short_name);
    }
}

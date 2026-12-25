<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * About page "Protecting Borneo's natural heritage": every figure in the
 * conservation story comes from the areas' own records.
 */
class ConservationStoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_chapter_figures_come_from_the_area_records(): void
    {
        $danum = ConservationArea::factory()->create(['code' => 'DVCA', 'slug' => 'danum-valley', 'short_name' => 'Danum Valley', 'is_active' => true,
            'area_hectares' => 43800, 'wildlife' => ['Orangutan', 'Sun Bear'], 'highlights' => ['Research programs']]);
        ConservationArea::factory()->create(['code' => 'MBCA', 'slug' => 'maliau-basin', 'short_name' => 'Maliau Basin', 'is_active' => true,
            'area_hectares' => 58840, 'wildlife' => ['Bornean Orangutan', 'Banteng'], 'highlights' => []]);
        ConservationArea::factory()->create(['code' => 'INFAPRO', 'slug' => 'infapro', 'short_name' => 'INFAPRO', 'is_active' => true,
            'area_hectares' => 25000, 'wildlife' => ['Hornbill'], 'highlights' => []]);
        ConservationArea::factory()->create(['code' => 'INIKEA', 'slug' => 'inikea', 'short_name' => 'INIKEA', 'is_active' => true,
            'area_hectares' => 25000, 'wildlife' => [], 'highlights' => []]);
        Package::factory()->count(2)->create(['conservation_area_id' => $danum->id, 'is_active' => true]);

        $response = $this->get(route('about'))->assertOk()->assertSee("Protecting Borneo's natural heritage", false);
        $chapters = collect($response->viewData('chapters'))->keyBy('key');

        $this->assertSame(['biodiversity', 'conservation', 'restoration', 'community', 'tourism'], $chapters->keys()->all());
        // Orangutan and Bornean Orangutan are one species; only the main conservation areas count.
        $this->assertSame('3', $chapters['biodiversity']['stat']['value']);
        $this->assertSame('102,640', $chapters['conservation']['stat']['value']);
        $this->assertSame('hectares protected across 2 conservation areas', $chapters['conservation']['stat']['label']);
        $this->assertSame('50,000', $chapters['restoration']['stat']['value']);
        $this->assertStringStartsWith('INFAPRO and INIKEA replant', $chapters['restoration']['text']);
        $this->assertSame('2', $chapters['tourism']['stat']['value']);
        $this->assertStringContainsString('research and education programmes at Danum Valley', $chapters['tourism']['text']);

        $response->assertSee('50,000')->assertSee('hectares under rehabilitation')
            ->assertSee('href="'.route('home').'#wildlife"', false);
        $this->get(route('home'))->assertOk()->assertSee('id="wildlife"', false);
    }
}

<?php

use App\Services\Rates\RateChangeLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Customised tours: Maliau Basin and Imbak Canyon had copies of Danum
 * Valley's accommodation, extra mattress and transfers. They are switched
 * off (not deleted) until the areas' own prices are entered; the other
 * customised-tour rates are the same for all three areas.
 */
return new class extends Migration
{
    private const CATEGORIES = ['ACCOMMODATION', 'ACCOMMODATION_EXTRA', 'TRANSPORT'];

    private function items()
    {
        return DB::table('customised_items as i')
            ->join('conservation_areas as a', 'a.id', '=', 'i.conservation_area_id')
            ->join('rate_cards as c', 'c.id', '=', 'i.rate_card_id')
            ->whereIn('a.code', ['MBCA', 'ICCA'])
            ->where('c.status', '!=', 'ARCHIVED')
            ->whereIn('i.category', self::CATEGORIES)
            ->select('i.id', 'i.rate_card_id', 'i.is_active');
    }

    public function up(): void
    {
        $logger = app(RateChangeLogger::class);
        foreach ($this->items()->where('i.is_active', true)->get() as $item) {
            $logger->log($item->rate_card_id, 'customised_items', $item->id, 'is_active', '1', '0');
            DB::table('customised_items')->where('id', $item->id)->update(['is_active' => false]);
        }
    }

    public function down(): void
    {
        DB::table('customised_items')->whereIn('id', $this->items()->pluck('i.id'))->update(['is_active' => true]);
    }
};

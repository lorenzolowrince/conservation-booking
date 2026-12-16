<?php

use App\Models\RateCard;
use App\Services\PackagePriceGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tourism tax is charged per room per night, not per guest (docs/visitor-rates.md):
 * package prices on every card that is not archived are worked out again. Manual
 * overrides are kept. Also switches off the 7D6N Maliau Basin Full Circuit
 * package, which has no price on the Maliau rate card.
 */
return new class extends Migration
{
    public function up(): void
    {
        $generator = app(PackagePriceGenerator::class);
        foreach (RateCard::where('status', '!=', RateCard::ARCHIVED)->pluck('id') as $cardId) {
            foreach (PackagePriceGenerator::pricedAreas((int) $cardId) as $areaId) {
                $generator->generate((int) $cardId, (int) $areaId);
            }
        }

        DB::table('packages')->where('slug', 'mbca-7d6n-full-circuit')->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('packages')->where('slug', 'mbca-7d6n-full-circuit')->update(['is_active' => true, 'updated_at' => now()]);
    }
};

<?php

use App\Support\CustomisedTour;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Customised tours ask about DSLR cameras (non-commercial) instead of
 * non-DSLR cameras. The charge is RM 0 until the DSLR rate is set; the old
 * rates are in the rate change history.
 */
return new class extends Migration
{
    public function up(): void
    {
        CustomisedTour::useDslrCameraFee();
    }

    public function down(): void
    {
        // The non-DSLR rates from the 2026 workbook, by category.
        $rates = ['CAT_A' => 5, 'CAT_B' => 5, 'CAT_C' => 10, 'CAT_D' => 20, 'CAT_E' => 20, 'CAT_F' => 20];
        $ids = DB::table('customised_items')->where('name', CustomisedTour::DSLR_CAMERA_FEE)->pluck('id');
        foreach (DB::table('visitor_categories')->whereIn('code', array_keys($rates))->pluck('id', 'code') as $code => $catId) {
            DB::table('customised_item_rates')->whereIn('customised_item_id', $ids)->where('visitor_category_id', $catId)
                ->update(['rate' => number_format($rates[$code], 2, '.', '')]);
        }
        DB::table('customised_items')->whereIn('id', $ids)->update(['name' => 'Non-DSLR Camera Fee', 'unit' => 'fee-entry']);
    }
};

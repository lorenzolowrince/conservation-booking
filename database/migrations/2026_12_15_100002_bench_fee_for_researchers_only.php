<?php

use App\Models\CustomisedItem;
use App\Services\Rates\RateChangeLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The bench fee is charged to researchers only (docs/customised-tours.md):
// set every Bench Fee item still offered to everyone to the Researcher type.
// Logged in the rate change log.
return new class extends Migration
{
    public function up(): void
    {
        $researcher = DB::table('customised_visitor_types')->where('code', 'RESEARCHER')->value('id');
        if (! $researcher) {
            return;
        }
        $logger = app(RateChangeLogger::class);
        foreach (CustomisedItem::where('name', 'Bench Fee')->whereNull('customised_visitor_type_id')->get() as $item) {
            $logger->update($item->rate_card_id, $item, ['customised_visitor_type_id' => $researcher]);
        }
    }

    public function down(): void
    {
        $researcher = DB::table('customised_visitor_types')->where('code', 'RESEARCHER')->value('id');
        CustomisedItem::where('name', 'Bench Fee')->where('customised_visitor_type_id', $researcher)->update(['customised_visitor_type_id' => null]);
    }
};

<?php

use App\Models\RateCard;
use App\Services\Rates\PublishedRates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Published per-person package prices (docs/visitor-rates.md): areas whose
 * rate cards give final prices rather than itemised costs. Loads the Maliau
 * Basin and Imbak Canyon 2026 cards (valid until 31 March 2027) onto every
 * card that is not archived and covers part of that period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('published_package_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('market', 5);                 // LOCAL, INTL
            $table->foreignId('rate_room_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stay_duration_id')->constrained();
            $table->string('occupancy', 6);              // SINGLE, TWIN, KID
            $table->decimal('price', 10, 2);             // per person, before SST
            $table->boolean('add_tourism_tax')->default(false); // INTL: + card tourism tax per night
            $table->unique(['rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id', 'stay_duration_id', 'occupancy'], 'published_package_rates_unique');
        });

        $cards = RateCard::where('status', '!=', RateCard::ARCHIVED)
            ->whereDate('valid_from', '<=', '2027-03-31')->whereDate('valid_to', '>=', '2026-02-01')->get();
        foreach ($cards as $card) {
            app(PublishedRates::class)->apply($card);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('published_package_rates');
    }
};

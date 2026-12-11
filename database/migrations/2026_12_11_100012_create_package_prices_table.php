<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_prices', function (Blueprint $table) {
            // GENERATED price list that booking screens read. Rebuilt by
            // App\Services\PackagePriceGenerator; never edit amounts by hand.
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('market', 5);
            $table->foreignId('rate_room_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stay_duration_id')->constrained();
            $table->string('occupancy', 6); // SINGLE, TWIN, KID
            $table->decimal('compulsory_fee', 10, 2);
            $table->decimal('experience_amount', 10, 2); // incl. admin charge
            $table->decimal('room_amount', 10, 2);       // incl. admin charge
            $table->decimal('subtotal', 10, 2);
            $table->decimal('subtotal_rounded', 10, 2);
            $table->decimal('sst_amount', 10, 2);
            $table->decimal('ttx_amount', 10, 2);
            $table->decimal('final_total', 10, 2);
            $table->decimal('manual_override_total', 10, 2)->nullable(); // set only with a reason
            $table->string('override_reason')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->unique(['rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id', 'stay_duration_id', 'occupancy'], 'package_prices_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_prices');
    }
};

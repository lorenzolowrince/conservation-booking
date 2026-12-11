<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_item_rates', function (Blueprint $table) {
            // Daily rates. Room type / stay duration are NULL when the rate is
            // the same for all; the most specific row wins.
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('market', 5); // LOCAL, INTL
            $table->foreignId('rate_item_id')->constrained();
            $table->foreignId('rate_room_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('stay_duration_id')->nullable()->constrained();
            $table->decimal('adult_rate', 10, 2)->default(0);
            $table->decimal('child_rate', 10, 2)->default(0);
            $table->unique(['rate_card_id', 'conservation_area_id', 'market', 'rate_item_id', 'rate_room_type_id', 'stay_duration_id'], 'package_item_rates_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_item_rates');
    }
};

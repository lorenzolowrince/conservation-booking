<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_visit_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            // NULL = applies to everyone (e.g. INFAPRO "Visit Nursery").
            $table->foreignId('visitor_category_id')->nullable()->constrained();
            $table->string('item_name', 120)->default('Day Visit Entry');
            $table->decimal('malaysian_rate', 10, 2)->default(0); // 0 = FOC
            $table->decimal('non_malaysian_rate', 10, 2)->default(0);
            $table->string('unit', 20)->default('person');
            $table->unique(['rate_card_id', 'conservation_area_id', 'visitor_category_id', 'item_name'], 'day_visit_rates_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_visit_rates');
    }
};

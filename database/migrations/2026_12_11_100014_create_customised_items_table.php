<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customised_items', function (Blueprint $table) {
            // Customised-tour quotation items, priced per visitor category.
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('section', 60); // Accommodation, Dining, Logistics ...
            $table->string('name', 120);
            $table->string('unit', 30);    // room-night, person-day, guide-day ...
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customised_items');
    }
};

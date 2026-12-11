<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_components', function (Blueprint $table) {
            // What goes into a package and how many times:
            // FIXED = qty_fixed, NIGHTS, DAYS, NIGHTS_MINUS_1.
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_item_id')->constrained();
            $table->string('qty_basis', 16)->default('FIXED');
            $table->decimal('qty_fixed', 6, 2)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->unique(['rate_card_id', 'conservation_area_id', 'rate_item_id'], 'package_components_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_components');
    }
};

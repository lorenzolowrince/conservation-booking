<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('add_on_items', function (Blueprint $table) {
            // Add-ons sold with packages (Night Drive, Private Guide ...).
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->decimal('malaysian_rate', 10, 2);
            $table->decimal('non_malaysian_rate', 10, 2);
            $table->string('unit', 20); // pax, way
            $table->unsignedTinyInteger('min_pax')->nullable();
            $table->unsignedTinyInteger('max_pax')->nullable();
            $table->unsignedTinyInteger('min_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unique(['rate_card_id', 'conservation_area_id', 'code'], 'add_on_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('add_on_items');
    }
};

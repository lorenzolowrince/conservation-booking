<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activities and attractions, each belonging to one conservation area
 * (brief Part 8). An activity can take its price from a rate-card add-on
 * (add_on_code), so a price is never kept in two places; otherwise it has
 * its own price. Starts empty: activities are entered by administrators.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conservation_area_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->string('schedule', 255)->nullable();         // availability, e.g. "Daily, 7:30 pm"
            $table->unsignedSmallInteger('min_pax')->nullable();
            $table->unsignedSmallInteger('max_pax')->nullable();  // capacity per session
            $table->string('add_on_code', 50)->nullable();        // price from the rate card's add-on with this code
            $table->decimal('price_malaysian', 10, 2)->nullable();
            $table->decimal('price_non_malaysian', 10, 2)->nullable();
            $table->string('price_unit', 30)->nullable();         // per person, per group...
            $table->string('image')->nullable();                  // ResponsiveImage key
            $table->string('image_alt', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['conservation_area_id', 'slug']);
            $table->index(['conservation_area_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};

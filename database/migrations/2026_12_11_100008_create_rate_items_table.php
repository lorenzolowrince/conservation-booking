<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_items', function (Blueprint $table) {
            // Item catalogue (rows of the Excel "DV FIT" sheets).
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('item_group', 60); // Conservation Fund, Accommodation, F&B ...
            $table->string('unit', 20);       // entry, night, day, pax, trip
            $table->string('price_bucket', 12); // COMPULSORY (no admin charge), EXPERIENCE, ROOM
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_items');
    }
};

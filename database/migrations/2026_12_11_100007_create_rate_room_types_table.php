<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_room_types', function (Blueprint $table) {
            // Room types priced by the package rate card. Separate from the
            // existing accommodation_types (which drives availability); a row
            // may link to one so bookings can still check inventory.
            $table->id();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 20); // SUPDLX, DLX, STD, HOSTEL, TENT
            $table->string('name', 120);
            $table->boolean('allow_single')->default(true);
            $table->boolean('allow_twin')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unique(['conservation_area_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_room_types');
    }
};

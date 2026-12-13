<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Named rooms (units) of each accommodation type, and which rooms each
 * booking has been given. Availability is still decided by
 * accommodation_types.total_units; rooms say which guest sleeps where.
 * Adds tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accommodation_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_type_id')->constrained()->cascadeOnDelete();
            // Copied from the accommodation type so lists can be limited by area.
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['accommodation_type_id', 'name']);
        });

        Schema::create('booking_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            // A room with assignments cannot be deleted (only deactivated).
            $table->foreignId('accommodation_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['booking_id', 'accommodation_unit_id']);
            $table->index('accommodation_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_rooms');
        Schema::dropIfExists('accommodation_units');
    }
};

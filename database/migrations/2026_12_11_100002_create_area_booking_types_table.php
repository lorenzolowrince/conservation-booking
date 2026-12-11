<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_booking_types', function (Blueprint $table) {
            // Which booking types each conservation area offers.
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_type_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->primary(['conservation_area_id', 'booking_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_booking_types');
    }
};

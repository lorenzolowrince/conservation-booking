<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // PACKAGE, DAY_VISIT, CUSTOMISED
            $table->string('name', 60);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_types');
    }
};

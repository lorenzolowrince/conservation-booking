<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_durations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique(); // 3D2N, 4D3N, 5D4N
            $table->unsignedTinyInteger('days');
            $table->unsignedTinyInteger('nights');
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_durations');
    }
};

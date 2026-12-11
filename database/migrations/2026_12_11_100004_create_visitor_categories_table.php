<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_categories', function (Blueprint $table) {
            // Day-visit age groups and customised-tour categories (CAT A-F).
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->unsignedTinyInteger('age_min')->nullable();
            $table->unsignedTinyInteger('age_max')->nullable();
            $table->string('usage_type', 12); // DAY_VISIT, CUSTOMISED, PACKAGE
            $table->string('market', 5)->nullable(); // LOCAL, INTL (customised categories)
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_categories');
    }
};

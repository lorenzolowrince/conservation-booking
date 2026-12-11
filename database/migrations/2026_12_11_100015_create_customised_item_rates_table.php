<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customised_item_rates', function (Blueprint $table) {
            // No row for a category = item not offered to that category.
            $table->id();
            $table->foreignId('customised_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visitor_category_id')->constrained();
            $table->decimal('rate', 10, 2);
            $table->unique(['customised_item_id', 'visitor_category_id'], 'customised_item_rates_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customised_item_rates');
    }
};

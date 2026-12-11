<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('child_room_rules', function (Blueprint $table) {
            // How a child's (7-12) room cost is charged per room type:
            // MATTRESS = mattress child rate x nights; KID_SHARED = room child
            // rate x nights / 2; KID_OWN = room child rate x nights.
            $table->id();
            $table->foreignId('rate_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->string('market', 5);
            $table->foreignId('rate_room_type_id')->constrained()->cascadeOnDelete();
            $table->string('basis', 12);
            $table->unique(['rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id'], 'child_room_rules_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('child_room_rules');
    }
};

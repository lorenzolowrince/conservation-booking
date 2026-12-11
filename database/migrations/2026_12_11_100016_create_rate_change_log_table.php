<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_change_log', function (Blueprint $table) {
            // Field-level audit of every rate change. No foreign key on the
            // rate card, so the history survives a deleted draft. NULL for
            // changes not tied to one card (booking types per area).
            $table->id();
            $table->unsignedBigInteger('rate_card_id')->nullable()->index();
            $table->string('table_name', 60);
            $table->unsignedBigInteger('record_id');
            $table->string('field_name', 60);
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_change_log');
    }
};

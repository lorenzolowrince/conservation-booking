<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_cards', function (Blueprint $table) {
            // One yearly version of every rate, plus the tax settings.
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('year');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('status', 10)->default('DRAFT'); // DRAFT, ACTIVE, ARCHIVED
            $table->decimal('admin_charge_pct', 5, 2)->default(5);    // on experience + room
            $table->decimal('sst_pct', 5, 2)->default(8);             // on the rounded subtotal
            $table->decimal('ttx_per_night_intl', 8, 2)->default(10); // tourism tax, non-Malaysians
            $table->decimal('round_up_to', 8, 2)->default(10);        // round pre-tax subtotal UP to nearest
            $table->text('transfer_schedule_note')->nullable();       // shown to guests with package add-ons
            $table->foreignId('cloned_from_id')->nullable()->constrained('rate_cards')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'valid_from', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_cards');
    }
};

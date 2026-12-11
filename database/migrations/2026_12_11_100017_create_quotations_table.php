<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md): customised-tour quotations.
// Rates and totals are copied onto the quotation, so later rate changes never
// alter a quotation already issued.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_no', 20)->unique(); // QT-2026-0001
            $table->foreignId('rate_card_id')->constrained();
            $table->foreignId('conservation_area_id')->constrained();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('client_name');          // client / group
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email')->nullable();
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->unsignedSmallInteger('nights');
            $table->string('visitor_type', 120)->nullable();
            $table->foreignId('visitor_category_id')->constrained();
            $table->unsignedSmallInteger('adults')->default(0);
            $table->unsignedSmallInteger('children')->default(0);
            $table->unsignedSmallInteger('guides')->default(0); // default ceil(pax / 6)
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->string('discount_reference')->nullable(); // official letter reference
            $table->decimal('admin_charge_pct', 5, 2);
            $table->decimal('admin_charge', 10, 2);
            $table->decimal('total_before_sst', 10, 2);
            $table->decimal('sst_pct', 5, 2);
            $table->decimal('sst_amount', 10, 2);
            $table->decimal('ttx_amount', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('deposit', 10, 2)->default(0);
            $table->decimal('balance', 10, 2);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customised_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('section', 60);
            $table->string('description', 120);
            $table->string('unit', 30);
            $table->decimal('qty', 8, 2);
            $table->decimal('rate', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->smallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};

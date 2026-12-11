<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visitor Rates module (docs/visitor-rates.md): the price breakdown of a
// booking, copied when the booking is made. Later rate changes never alter a
// booking already made (test E4). New table only; `bookings` is unchanged.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_price_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            // NULL = priced the existing way (package/accommodation prices).
            $table->foreignId('rate_card_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);               // PACKAGE, ADDON, DAY_VISIT, TO_CONFIRM, LEGACY
            $table->string('description');
            $table->string('market', 10)->nullable(); // LOCAL / INTL
            $table->foreignId('rate_room_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stay_duration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('occupancy', 10)->nullable(); // SINGLE / TWIN / KID
            $table->foreignId('visitor_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('add_on_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 10, 2)->nullable(); // NULL = price to be confirmed by staff
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('included_tax', 10, 2)->default(0); // SST/TTX already inside amount
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_price_lines');
    }
};

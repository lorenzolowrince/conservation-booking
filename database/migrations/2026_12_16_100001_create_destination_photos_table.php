<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photos uploaded in Admin > Destination Photos for the destinations that are
 * not a conservation area (config/site.php `destinations` with no `area`,
 * e.g. Community-Based Tourism). One row per destination key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destination_photos', function (Blueprint $table) {
            $table->id();
            $table->string('destination', 100)->unique();
            $table->string('image_key');
            $table->string('credit', 200)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destination_photos');
    }
};

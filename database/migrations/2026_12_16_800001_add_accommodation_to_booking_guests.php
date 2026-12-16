<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customised tours: where each guest stays (null = no accommodation). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_guests', function (Blueprint $table) {
            $table->string('accommodation', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_guests', function (Blueprint $table) {
            $table->dropColumn('accommodation');
        });
    }
};

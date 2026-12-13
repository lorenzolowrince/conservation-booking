<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Visitor information and directions for the public destination page (brief 1.2). They start empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conservation_areas', function (Blueprint $table) {
            $table->text('visitor_info')->nullable()->after('address');
            $table->text('directions')->nullable()->after('visitor_info');
            $table->decimal('latitude', 9, 6)->nullable()->after('directions');
            $table->decimal('longitude', 9, 6)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('conservation_areas', function (Blueprint $table) {
            $table->dropColumn(['visitor_info', 'directions', 'latitude', 'longitude']);
        });
    }
};

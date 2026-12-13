<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Contact details for each area, filled in by its admins. Empty until then. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conservation_areas', function (Blueprint $table) {
            $table->string('contact_phone', 50)->nullable()->after('location');
            $table->string('contact_email')->nullable()->after('contact_phone');
            $table->text('address')->nullable()->after('contact_email');
        });
    }

    public function down(): void
    {
        Schema::table('conservation_areas', function (Blueprint $table) {
            $table->dropColumn(['contact_phone', 'contact_email', 'address']);
        });
    }
};

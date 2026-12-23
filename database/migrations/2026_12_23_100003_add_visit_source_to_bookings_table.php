<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website Visits, phase 3: how a guest found the website, copied onto their
 * public booking (channel, referring site, campaign). No link to the visit
 * record itself. See docs/website-visits.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('visit_channel', 20)->nullable()->after('channel');
            $table->string('visit_referrer', 190)->nullable()->after('visit_channel');
            $table->string('visit_campaign', 150)->nullable()->after('visit_referrer');
            $table->index(['source', 'visit_channel']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['source', 'visit_channel']);
            $table->dropColumn(['visit_channel', 'visit_referrer', 'visit_campaign']);
        });
    }
};

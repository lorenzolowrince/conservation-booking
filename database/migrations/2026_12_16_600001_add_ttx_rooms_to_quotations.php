<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tourism tax is charged per room per night: a customised-tour quotation
 * records how many rooms the international guests use (docs/visitor-rates.md).
 * Null on quotations made before, which charged it per guest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->unsignedSmallInteger('ttx_rooms')->nullable()->after('intl_pax');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('ttx_rooms');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fills each area's reservation phone and email (shown on its page) where an
 * admin has not set one. Values from the reservations team, 2026-12-16; they
 * match config/site.php contact.reservations.
 */
return new class extends Migration
{
    private const PHONES = [
        '+60 12-348 8437' => ['DVCA', 'INFAPRO', 'LANGOM'],
        '+60 17-348 8435' => ['MBCA', 'INIKEA'],
        '+60 17-348 8433' => ['ICCA', 'TRCA', 'SCCA'],
    ];

    public function up(): void
    {
        $empty = fn ($q, string $col) => $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, ''));

        foreach (self::PHONES as $phone => $codes) {
            $empty(DB::table('conservation_areas')->whereIn('code', $codes), 'contact_phone')
                ->update(['contact_phone' => $phone]);
            $empty(DB::table('conservation_areas')->whereIn('code', $codes), 'contact_email')
                ->update(['contact_email' => 'reservations@borneorefugia.com.my']);
        }
    }

    public function down(): void
    {
        // Leaves the contacts in place: they may have been edited since.
    }
};

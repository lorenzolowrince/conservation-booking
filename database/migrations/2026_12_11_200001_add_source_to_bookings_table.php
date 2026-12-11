<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a booking came from: the public website, an admin creating it by hand
 * (with the offline channel: walk-in, phone, email, other) or an Excel import,
 * and which staff member created it. Adds columns only; no existing data is
 * changed apart from filling the new columns for existing bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('source', 20)->default('public')->after('booking_type');
            $table->string('channel', 20)->nullable()->after('source');
            $table->foreignId('created_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
            $table->index('source');
        });

        // Existing bookings: work out the source from the audit log. Bookings
        // made through the booking form or admin screen have a
        // "booking.created" entry; the actor tells which. Imports have none.
        $staffIds = DB::table('users')->whereIn('role', ['super_admin', 'admin', 'staff'])->pluck('id')->all();

        foreach (DB::table('bookings')->get(['id']) as $booking) {
            $created = DB::table('activity_logs')
                ->where('action', 'booking.created')
                ->where('subject_type', 'App\\Models\\Booking')
                ->where('subject_id', $booking->id)
                ->orderBy('id')
                ->first(['user_id']);

            $update = match (true) {
                $created === null => ['source' => 'import'],
                $created->user_id !== null && in_array($created->user_id, $staffIds) => ['source' => 'admin', 'created_by' => $created->user_id],
                default => ['source' => 'public'],
            };

            DB::table('bookings')->where('id', $booking->id)->update($update);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['source', 'channel']);
        });
    }
};

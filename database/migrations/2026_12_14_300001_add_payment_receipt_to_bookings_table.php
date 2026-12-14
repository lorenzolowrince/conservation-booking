<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proof of payment uploaded by the guest (docs/rooms-and-payments.md):
 * the stored file name, when it arrived, and when staff checked it. Adds
 * nullable columns only; no existing value is changed. Also adds the
 * payments.approve permission (confirm a payment after checking the receipt).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('receipt_file')->nullable()->after('payment_method');
            $table->timestamp('receipt_uploaded_at')->nullable()->after('receipt_file');
            $table->timestamp('receipt_checked_at')->nullable()->after('receipt_uploaded_at');
            $table->index(['status', 'receipt_checked_at']);
        });

        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['status', 'receipt_checked_at']);
            $table->dropColumn(['receipt_file', 'receipt_uploaded_at', 'receipt_checked_at']);
        });
    }
};

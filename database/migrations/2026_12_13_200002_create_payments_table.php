<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A record of every payment and refund on a booking. bookings.payment_status
 * is kept, and is now worked out from these records.
 *
 * Backfill: each booking already marked "paid" gets one payment for its total;
 * each booking marked "refunded" gets that payment and a matching refund.
 * The backfilled rows are labelled so they can be told apart. Adds a table
 * only; no existing value is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // payment | refund
            $table->decimal('amount', 10, 2); // always positive
            $table->string('method', 30)->nullable();
            $table->string('reference', 100)->nullable();
            $table->date('paid_on');
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            // Mistakes are voided, never deleted.
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['conservation_area_id', 'paid_on']);
            $table->index(['booking_id', 'voided_at']);
        });

        $now = now();
        DB::table('bookings')->whereIn('payment_status', ['paid', 'refunded'])->where('total_amount', '>', 0)
            ->orderBy('id')
            ->get(['id', 'conservation_area_id', 'total_amount', 'payment_status', 'payment_method', 'confirmed_at', 'created_at', 'updated_at'])
            ->each(function ($b) use ($now) {
                $paidOn = substr((string) ($b->confirmed_at ?? $b->created_at ?? $now), 0, 10);
                $row = [
                    'booking_id' => $b->id,
                    'conservation_area_id' => $b->conservation_area_id,
                    'amount' => $b->total_amount,
                    'method' => $b->payment_method ?: null,
                    'reference' => null,
                    'recorded_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                DB::table('payments')->insert($row + [
                    'type' => 'payment', 'paid_on' => $paidOn,
                    'notes' => 'Recorded automatically: the booking was marked paid before payment records existed.',
                ]);
                if ($b->payment_status === 'refunded') {
                    DB::table('payments')->insert($row + [
                        'type' => 'refund', 'paid_on' => substr((string) ($b->updated_at ?? $now), 0, 10),
                        'notes' => 'Recorded automatically: the booking was marked refunded before payment records existed.',
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};

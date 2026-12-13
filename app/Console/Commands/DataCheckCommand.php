<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only integrity check of the live records (Phase 6: historical data
 * integrity). Changes nothing. Exit code 1 when a problem is found.
 *
 *   php artisan data:check
 */
class DataCheckCommand extends Command
{
    protected $signature = 'data:check {--limit=10 : Examples to list per problem}';

    protected $description = 'Check bookings, payments, rooms and access records for inconsistencies (read only)';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $checks = [
            'Booking references unique' => DB::table('bookings')->select('booking_ref')->groupBy('booking_ref')->havingRaw('COUNT(*) > 1')->pluck('booking_ref'),
            'Check-out not before check-in' => Booking::whereColumn('check_out_date', '<', 'check_in_date')->pluck('booking_ref'),
            'Booking status is a known one' => Booking::whereNotIn('status', ['pending', 'confirmed', 'completed', 'cancelled'])->pluck('booking_ref'),
            'Payment status is a known one' => Booking::whereNotIn('payment_status', ['unpaid', 'paid', 'refunded'])->pluck('booking_ref'),
            'Accommodation belongs to the booking\'s area' => Booking::join('accommodation_types as t', 't.id', '=', 'bookings.accommodation_type_id')
                ->whereColumn('t.conservation_area_id', '!=', 'bookings.conservation_area_id')->pluck('bookings.booking_ref'),
            'Package belongs to the booking\'s area' => Booking::join('packages as p', 'p.id', '=', 'bookings.package_id')
                ->whereColumn('p.conservation_area_id', '!=', 'bookings.conservation_area_id')->pluck('bookings.booking_ref'),
            'Payment area matches its booking' => Payment::join('bookings as b', 'b.id', '=', 'payments.booking_id')
                ->whereColumn('b.conservation_area_id', '!=', 'payments.conservation_area_id')->pluck('b.booking_ref'),
            'Payment amounts are positive' => Payment::where('amount', '<=', 0)->pluck('id')->map(fn ($id) => "payment #{$id}"),
            'Refunds never exceed payments' => $this->overRefunded(),
            'Payment status agrees with the payment records' => $this->statusMismatches(),
            'Assigned room belongs to the booked accommodation' => DB::table('booking_rooms as br')
                ->join('bookings as b', 'b.id', '=', 'br.booking_id')->join('accommodation_units as u', 'u.id', '=', 'br.accommodation_unit_id')
                ->where(fn ($q) => $q->whereColumn('u.accommodation_type_id', '!=', 'b.accommodation_type_id')->orWhereNull('b.accommodation_type_id'))
                ->pluck('b.booking_ref'),
            'No room given to two overlapping active bookings' => $this->roomOverlaps(),
            'Admin-panel users have at least one area' => User::whereIn('role', ['admin', 'staff', 'viewer'])->where('is_active', true)
                ->where('all_areas', false)->whereDoesntHave('areas')->pluck('email'),
        ];

        $failed = 0;
        foreach ($checks as $label => $bad) {
            $bad = collect($bad)->unique()->values();
            if ($bad->isEmpty()) {
                $this->line("  [ok] {$label}");
                continue;
            }
            $failed++;
            $this->error("  [!!] {$label}: {$bad->count()}");
            $bad->take($limit)->each(fn ($x) => $this->line("       - {$x}"));
        }

        $this->newLine();
        $this->line(sprintf('Bookings %d · payments %d (%d voided) · named rooms %d · users %d',
            Booking::count(), Payment::count(), Payment::whereNotNull('voided_at')->count(), DB::table('accommodation_units')->count(), User::count()));

        if ($failed) {
            $this->error("{$failed} check(s) found problems.");

            return self::FAILURE;
        }
        $this->info('All checks passed.');

        return self::SUCCESS;
    }

    /** Net received per booking, from valid payment records. */
    private function sums()
    {
        return Payment::valid()->selectRaw('booking_id, type, SUM(amount) as s')->groupBy('booking_id', 'type')->get()
            ->groupBy('booking_id')->map(fn ($rows) => [
                'paid' => (float) ($rows->firstWhere('type', Payment::TYPE_PAYMENT)?->s ?? 0),
                'refunded' => (float) ($rows->firstWhere('type', Payment::TYPE_REFUND)?->s ?? 0),
            ]);
    }

    private function overRefunded()
    {
        $ids = $this->sums()->filter(fn ($s) => round($s['refunded'] - $s['paid'], 2) > 0)->keys();

        return Booking::whereIn('id', $ids->all() ?: [0])->pluck('booking_ref');
    }

    /** Same rule as PaymentService::refreshStatus. */
    private function statusMismatches()
    {
        $sums = $this->sums();

        return Booking::get(['id', 'booking_ref', 'total_amount', 'payment_status'])->filter(function (Booking $b) use ($sums) {
            $s = $sums[$b->id] ?? ['paid' => 0.0, 'refunded' => 0.0];
            $net = round($s['paid'] - $s['refunded'], 2);
            $total = round((float) $b->total_amount, 2);
            $expected = match (true) {
                $s['refunded'] > 0 && $net < $total => 'refunded',
                $total > 0 && $net >= $total => 'paid',
                default => 'unpaid',
            };

            return $expected !== $b->payment_status;
        })->map(fn (Booking $b) => "{$b->booking_ref} ({$b->payment_status})")->values();
    }

    private function roomOverlaps()
    {
        return DB::table('booking_rooms as r1')
            ->join('booking_rooms as r2', fn ($j) => $j->on('r1.accommodation_unit_id', '=', 'r2.accommodation_unit_id')->on('r1.booking_id', '<', 'r2.booking_id'))
            ->join('bookings as b1', 'b1.id', '=', 'r1.booking_id')->join('bookings as b2', 'b2.id', '=', 'r2.booking_id')
            ->whereIn('b1.status', ['pending', 'confirmed'])->whereIn('b2.status', ['pending', 'confirmed'])
            ->whereColumn('b1.check_in_date', '<', 'b2.check_out_date')->whereColumn('b2.check_in_date', '<', 'b1.check_out_date')
            ->get(['b1.booking_ref as a', 'b2.booking_ref as b'])->map(fn ($r) => "{$r->a} / {$r->b}");
    }
}

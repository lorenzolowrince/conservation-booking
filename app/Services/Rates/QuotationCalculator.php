<?php

namespace App\Services\Rates;

use App\Support\Money;

/**
 * Customised-tour quotation totals (Excel quotation sheet):
 *   subtotal              = sum(qty x rate)
 *   - discount            (needs an official letter reference)
 *   + admin charge        = (subtotal - discount) x admin%
 *   = total before SST
 *   + SST                 = total before SST x sst%
 *   + TTX                 = international guests only: per room per night x nights x rooms
 *   = total
 *   - deposit             = balance payable
 * Every step rounds half-up to 2 decimals.
 */
class QuotationCalculator
{
    /**
     * $rooms: the rooms the international guests use (tourism tax is per room).
     *
     * @param  list<array{qty: mixed, rate: mixed}>  $lines
     * @return array{lines: list<string>, subtotal: string, admin_charge: string, total_before_sst: string,
     *               sst_amount: string, ttx_amount: string, total: string, balance: string}
     */
    public function calculate(array $lines, $discount, $adminPct, $sstPct, $ttxPerNight, int $nights, int $rooms, bool $foreign, $deposit): array
    {
        $amounts = [];
        $subtotal = 0;
        foreach ($lines as $line) {
            // qty and rate both have 2 decimals: cents x hundredths / 100.
            $amount = Money::divideHalfUp(Money::cents($line['rate']) * Money::cents($line['qty']), 100);
            $amounts[] = Money::format($amount);
            $subtotal += $amount;
        }

        $net = $subtotal - Money::cents($discount);
        $admin = Money::percentOf($net, $adminPct);
        $beforeSst = $net + $admin;
        $sst = Money::percentOf($beforeSst, $sstPct);
        $ttx = $foreign ? Money::cents($ttxPerNight) * $nights * $rooms : 0;
        $total = $beforeSst + $sst + $ttx;

        return [
            'lines' => $amounts,
            'subtotal' => Money::format($subtotal),
            'admin_charge' => Money::format($admin),
            'total_before_sst' => Money::format($beforeSst),
            'sst_amount' => Money::format($sst),
            'ttx_amount' => Money::format($ttx),
            'total' => Money::format($total),
            'balance' => Money::format($total - Money::cents($deposit)),
        ];
    }
}

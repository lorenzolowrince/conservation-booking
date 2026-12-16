<?php

namespace App\Services;

use App\Models\PackagePrice;
use App\Models\RateCard;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds package_prices for one rate card and area from package_item_rates,
 * package_components, child_room_rules and the card's charge settings.
 *
 * Formula (reproduces the 2026 Excel sheets), per person:
 *   compulsory = sum(COMPULSORY components x qty)                    -- no admin charge
 *   experience = sum(EXPERIENCE components x qty) x (1 + admin%)
 *   room       = Single: room x nights | Twin: room x nights / 2
 *                Child:  per child_room_rules                         x (1 + admin%)
 *   subtotal   = compulsory + experience + room, rounded UP to the nearest round_up_to
 *   sst        = rounded subtotal x sst%
 *   ttx        = INTL only: ttx_per_night_intl x nights, per room: a single
 *                guest pays it all, twin sharers half each, a child sharing none
 *   final      = rounded subtotal + sst + ttx
 *
 * Every rounding is half-up to 2 decimals, as Excel does. The arithmetic is
 * done in whole numbers (amounts x 10,000) rather than floats, so a value
 * such as 379.575 rounds to 379.58 and never to 379.57 because of binary
 * representation.
 *
 * Published prices: an area whose rate card gives final per-person package
 * prices (Maliau Basin, Imbak Canyon) has them in published_package_rates.
 * For such an area the formula is not used: the published price is the
 * subtotal before tax, SST is added at the card's rate, and the card's
 * tourism tax per night is added for international guests where the row
 * says it applies. See docs/visitor-rates.md.
 *
 * Manual overrides (manual_override_total / override_reason) are kept when
 * prices are regenerated. Rows for room types or stay durations that are no
 * longer active are removed, so a booking can never be priced from them.
 */
class PackagePriceGenerator
{
    public const MARKETS = ['LOCAL', 'INTL'];

    /** Fixed-point scale: 1 RM = 10,000 units. */
    private const SCALE = 10000;

    /** @var array<string, array<string, list<object>>> market => item code => rate rows */
    private array $rates = [];

    /**
     * @return array{count: int, changes: list<array>} changes = rows whose final total differs
     *         from before (old_total is null for a new row)
     */
    public function generate(int $rateCardId, int $areaId): array
    {
        $card = RateCard::findOrFail($rateCardId);
        $this->loadRates($rateCardId, $areaId);

        $components = DB::table('package_components as c')
            ->join('rate_items as i', 'i.id', '=', 'c.rate_item_id')
            ->where('c.rate_card_id', $rateCardId)->where('c.conservation_area_id', $areaId)
            ->orderBy('c.sort_order')
            ->get(['c.qty_basis', 'c.qty_fixed', 'i.code', 'i.price_bucket']);
        $rooms = DB::table('rate_room_types')->where('conservation_area_id', $areaId)
            ->where('is_active', true)->orderBy('sort_order')->get();
        $durations = DB::table('stay_durations')->where('is_active', true)->orderBy('nights')->get();
        $kidRules = [];
        foreach (DB::table('child_room_rules')->where('rate_card_id', $rateCardId)->where('conservation_area_id', $areaId)->get() as $r) {
            $kidRules[$r->market][$r->rate_room_type_id] = $r->basis;
        }

        $adminFactor = self::SCALE + intdiv($this->units($card->admin_charge_pct), 100); // (1 + admin%) x SCALE
        $sstPct = $this->units($card->sst_pct);
        $step = $this->units($card->round_up_to);
        $ttxPerNight = $this->units($card->ttx_per_night_intl);

        $old = PackagePrice::where('rate_card_id', $rateCardId)->where('conservation_area_id', $areaId)
            ->get()->keyBy(fn ($p) => $this->key($p->market, $p->rate_room_type_id, $p->stay_duration_id, $p->occupancy));

        $rows = [];
        $now = now();
        $published = DB::table('published_package_rates')->where('rate_card_id', $rateCardId)->where('conservation_area_id', $areaId)->get();
        if ($published->isNotEmpty()) {
            $rows = $this->publishedRows($rateCardId, $areaId, $published, $rooms, $durations, $sstPct, $ttxPerNight, $now);
        }
        foreach ($published->isNotEmpty() ? [] : self::MARKETS as $market) {
            foreach ($rooms as $room) {
                foreach ($durations as $dur) {
                    $n = (int) $dur->nights;
                    $occupancies = array_filter([
                        $room->allow_single ? 'SINGLE' : null,
                        $room->allow_twin ? 'TWIN' : null,
                        'KID',
                    ]);

                    foreach ($occupancies as $occ) {
                        $col = $occ === 'KID' ? 'child_rate' : 'adult_rate';
                        $rate = fn (string $code) => $this->rate($market, $code, (int) $room->id, (int) $dur->id, $col);

                        $comp = $exp = 0;
                        foreach ($components as $c) {
                            $qty = match ($c->qty_basis) {
                                'FIXED' => $this->units($c->qty_fixed),
                                'NIGHTS' => $n * self::SCALE,
                                'DAYS' => (int) $dur->days * self::SCALE,
                                'NIGHTS_MINUS_1' => max($n - 1, 0) * self::SCALE,
                            };
                            $amount = $this->roundHalfUp($rate($c->code) * $qty, self::SCALE);
                            $c->price_bucket === 'COMPULSORY' ? $comp += $amount : $exp += $amount;
                        }

                        $roomCost = match ($occ) {
                            'SINGLE' => $rate('ROOM') * $n,
                            'TWIN' => intdiv($rate('ROOM') * $n, 2), // exact: units are 1/10,000 RM
                            'KID' => match ($kidRules[$market][$room->id] ?? 'MATTRESS') {
                                'MATTRESS' => $rate('MATTRESS') * $n,
                                'KID_SHARED' => intdiv($rate('ROOM') * $n, 2),
                                'KID_OWN' => $rate('ROOM') * $n,
                            },
                        };

                        $expA = $this->toCents($exp * $adminFactor, self::SCALE * self::SCALE);
                        $roomA = $this->toCents($roomCost * $adminFactor, self::SCALE * self::SCALE);
                        $compC = $this->toCents($comp, self::SCALE);
                        $sub = $compC + $expA + $roomA;
                        $stepC = intdiv($step, 100);
                        $rounded = $stepC > 0 ? intdiv($sub + $stepC - 1, $stepC) * $stepC : $sub;
                        $sst = $this->roundHalfUp($rounded * $sstPct, 100 * self::SCALE);
                        $kidShare = match ($kidRules[$market][$room->id] ?? 'MATTRESS') { 'KID_OWN' => 'SINGLE', 'KID_SHARED' => 'TWIN', default => 'KID' };
                        $ttx = $market === 'INTL' ? self::roomTaxShare(intdiv($ttxPerNight, 100) * $n, $occ === 'KID' ? $kidShare : $occ) : 0;

                        $rows[] = [
                            'rate_card_id' => $rateCardId,
                            'conservation_area_id' => $areaId,
                            'market' => $market,
                            'rate_room_type_id' => $room->id,
                            'stay_duration_id' => $dur->id,
                            'occupancy' => $occ,
                            'compulsory_fee' => $this->money($compC),
                            'experience_amount' => $this->money($expA),
                            'room_amount' => $this->money($roomA),
                            'subtotal' => $this->money($sub),
                            'subtotal_rounded' => $this->money($rounded),
                            'sst_amount' => $this->money($sst),
                            'ttx_amount' => $this->money($ttx),
                            'final_total' => $this->money($rounded + $sst + $ttx),
                            'generated_at' => $now,
                        ];
                    }
                }
            }
        }

        $changes = [];
        $keep = [];
        foreach ($rows as $row) {
            $key = $this->key($row['market'], $row['rate_room_type_id'], $row['stay_duration_id'], $row['occupancy']);
            $keep[$key] = true;
            $before = $old->get($key);
            if (! $before || $before->final_total !== $row['final_total']) {
                $changes[] = [
                    'market' => $row['market'],
                    'rate_room_type_id' => $row['rate_room_type_id'],
                    'stay_duration_id' => $row['stay_duration_id'],
                    'occupancy' => $row['occupancy'],
                    'old_total' => $before?->final_total,
                    'new_total' => $row['final_total'],
                    'has_override' => $before?->manual_override_total !== null,
                ];
            }
        }

        DB::transaction(function () use ($rows, $old, $keep) {
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('package_prices')->upsert(
                    $chunk,
                    ['rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id', 'stay_duration_id', 'occupancy'],
                    ['compulsory_fee', 'experience_amount', 'room_amount', 'subtotal', 'subtotal_rounded',
                        'sst_amount', 'ttx_amount', 'final_total', 'generated_at'],
                );
            }

            $stale = $old->reject(fn ($p, $key) => isset($keep[$key]))->pluck('id');
            if ($stale->isNotEmpty()) {
                PackagePrice::whereIn('id', $stale)->delete();
            }
        });

        return ['count' => count($rows), 'changes' => $changes];
    }

    /**
     * Rows for an area priced from published per-person prices: price before
     * tax + SST, + the guest's share of the per-room tourism tax for international
     * guests where it applies.
     */
    private function publishedRows(int $rateCardId, int $areaId, $published, $rooms, $durations, int $sstPct, int $ttxPerNight, $now): array
    {
        $roomIds = $rooms->pluck('id')->map(fn ($id) => (int) $id)->all();
        $nights = $durations->pluck('nights', 'id')->map(fn ($n) => (int) $n)->all();
        $rows = [];
        foreach ($published as $p) {
            if (! in_array((int) $p->rate_room_type_id, $roomIds, true) || ! isset($nights[$p->stay_duration_id])) {
                continue;
            }
            $price = $this->toCents($this->units($p->price), self::SCALE);
            $sst = $this->roundHalfUp($price * $sstPct, 100 * self::SCALE);
            $ttx = $p->market === 'INTL' && $p->add_tourism_tax
                ? self::roomTaxShare(intdiv($ttxPerNight, 100) * $nights[$p->stay_duration_id], $p->occupancy) : 0;
            $rows[] = [
                'rate_card_id' => $rateCardId,
                'conservation_area_id' => $areaId,
                'market' => $p->market,
                'rate_room_type_id' => (int) $p->rate_room_type_id,
                'stay_duration_id' => (int) $p->stay_duration_id,
                'occupancy' => $p->occupancy,
                'compulsory_fee' => '0.00',
                'experience_amount' => '0.00',
                'room_amount' => '0.00',
                'subtotal' => $this->money($price),
                'subtotal_rounded' => $this->money($price),
                'sst_amount' => $this->money($sst),
                'ttx_amount' => $this->money($ttx),
                'final_total' => $this->money($price + $sst + $ttx),
                'generated_at' => $now,
            ];
        }

        return $rows;
    }

    /**
     * One guest's share of the tourism tax, which is charged per room per
     * night (cents): a guest alone pays the room's tax, two sharing a room pay
     * half each, and a child sharing the adults' room pays none.
     */
    public static function roomTaxShare(int $roomTax, string $occupancy): int
    {
        return match ($occupancy) {
            'SINGLE' => $roomTax,
            'TWIN' => intdiv($roomTax + 1, 2),
            default => 0,
        };
    }

    /** Areas of a card whose package prices are generated: formula components or published prices. */
    public static function pricedAreas(int $rateCardId)
    {
        return DB::table('package_components')->where('rate_card_id', $rateCardId)->distinct()->pluck('conservation_area_id')
            ->merge(DB::table('published_package_rates')->where('rate_card_id', $rateCardId)->distinct()->pluck('conservation_area_id'))
            ->map(fn ($id) => (int) $id)->unique()->values();
    }

    /** Most specific rate wins: (room + duration) > room > duration > general. Returns units. */
    private function rate(string $market, string $code, int $roomId, int $durId, string $col): int
    {
        $best = null;
        $bestScore = -1;
        foreach ($this->rates[$market][$code] ?? [] as $r) {
            if ($r->rate_room_type_id !== null && (int) $r->rate_room_type_id !== $roomId) {
                continue;
            }
            if ($r->stay_duration_id !== null && (int) $r->stay_duration_id !== $durId) {
                continue;
            }
            $score = ($r->rate_room_type_id !== null) * 2 + ($r->stay_duration_id !== null);
            if ($score > $bestScore) {
                $best = $r;
                $bestScore = $score;
            }
        }

        return $best ? $this->units($best->{$col}) : 0;
    }

    private function loadRates(int $rateCardId, int $areaId): void
    {
        $this->rates = [];
        $rows = DB::table('package_item_rates as r')
            ->join('rate_items as i', 'i.id', '=', 'r.rate_item_id')
            ->where('r.rate_card_id', $rateCardId)->where('r.conservation_area_id', $areaId)
            ->get(['r.*', 'i.code']);
        foreach ($rows as $r) {
            $this->rates[$r->market][$r->code][] = $r;
        }
    }

    private function key(string $market, $roomId, $durId, string $occ): string
    {
        return "$market|$roomId|$durId|$occ";
    }

    /** A 2-decimal value (string, int or float from the database) as units of 1/10,000. */
    private function units($value): int
    {
        return (int) round((float) $value * self::SCALE);
    }

    /** Divide and round half-up (amounts here are never negative). */
    private function roundHalfUp(int $value, int $divisor): int
    {
        return intdiv($value * 2 + $divisor, $divisor * 2);
    }

    /** A value at the given scale, rounded half-up to whole cents. */
    private function toCents(int $value, int $scale): int
    {
        return $this->roundHalfUp($value, intdiv($scale, 100));
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}

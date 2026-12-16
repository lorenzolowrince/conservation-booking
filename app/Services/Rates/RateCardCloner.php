<?php

namespace App\Services\Rates;

use App\Models\RateCard;
use App\Services\PackagePriceGenerator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Copies a rate card and every rate table into a new DRAFT card, optionally
 * raising all rates by a percentage (rounded half-up to 2 decimals).
 * Package prices are then regenerated for the new card; manual overrides
 * are not carried over, as they were set for the old year.
 */
class RateCardCloner
{
    public function __construct(private PackagePriceGenerator $generator, private RateChangeLogger $logger)
    {
    }

    public function clone(RateCard $source, array $attributes, $increasePct = 0): RateCard
    {
        return DB::transaction(function () use ($source, $attributes, $increasePct) {
            $card = RateCard::create($attributes + $source->only([
                'admin_charge_pct', 'sst_pct', 'ttx_per_night_intl', 'round_up_to', 'transfer_schedule_note',
            ]) + [
                'status' => RateCard::DRAFT,
                'cloned_from_id' => $source->id,
            ]);

            $up = fn ($value) => (float) $increasePct === 0.0 ? $value : Money::increase($value, $increasePct);

            $this->copy('day_visit_rates', $source, $card, fn ($r) => [
                'malaysian_rate' => $up($r->malaysian_rate),
                'non_malaysian_rate' => $up($r->non_malaysian_rate),
            ]);
            $this->copy('package_item_rates', $source, $card, fn ($r) => [
                'adult_rate' => $up($r->adult_rate),
                'child_rate' => $up($r->child_rate),
            ]);
            $this->copy('package_components', $source, $card);
            $this->copy('child_room_rules', $source, $card);
            $this->copy('published_package_rates', $source, $card, fn ($r) => ['price' => $up($r->price)]);
            $this->copy('add_on_items', $source, $card, fn ($r) => [
                'malaysian_rate' => $up($r->malaysian_rate),
                'non_malaysian_rate' => $up($r->non_malaysian_rate),
            ]);

            foreach (DB::table('customised_items')->where('rate_card_id', $source->id)->orderBy('id')->get() as $item) {
                $newId = DB::table('customised_items')->insertGetId(
                    ['rate_card_id' => $card->id] + array_diff_key((array) $item, ['id' => 0, 'rate_card_id' => 0])
                );
                $rates = DB::table('customised_item_rates')->where('customised_item_id', $item->id)->get()
                    ->map(fn ($r) => [
                        'customised_item_id' => $newId,
                        'visitor_category_id' => $r->visitor_category_id,
                        'rate' => $up($r->rate),
                    ])->all();
                if ($rates) {
                    DB::table('customised_item_rates')->insert($rates);
                }
            }

            $areas = PackagePriceGenerator::pricedAreas($card->id);
            foreach ($areas as $areaId) {
                $this->generator->generate($card->id, $areaId);
            }

            $note = "Cloned from \"{$source->name}\"".((float) $increasePct !== 0.0 ? ", rates {$increasePct}%" : '');
            $this->logger->created($card->id, $card, $note);

            return $card;
        });
    }

    /** Copy every row of $table from one card to the other, with optional changed columns. */
    private function copy(string $table, RateCard $from, RateCard $to, ?callable $changes = null): void
    {
        $rows = DB::table($table)->where('rate_card_id', $from->id)->orderBy('id')->get()
            ->map(fn ($r) => array_merge(
                array_diff_key((array) $r, ['id' => 0]),
                ['rate_card_id' => $to->id],
                $changes ? $changes($r) : [],
            ))->all();

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Models\ConservationArea;
use App\Models\RateCard;
use App\Services\PackagePriceGenerator;
use Illuminate\Console\Command;

class GenerateRates extends Command
{
    protected $signature = 'rates:generate
                            {rateCardId : The rate card to generate prices for}
                            {area : Conservation area id or code, e.g. DVCA}
                            {--force : Do not ask before changing an ACTIVE card\'s live prices}';

    protected $description = 'Rebuild the package price list from the item rates, formula and charges';

    public function handle(PackagePriceGenerator $generator): int
    {
        $card = RateCard::find($this->argument('rateCardId'));
        if (! $card) {
            $this->error('Rate card not found.');

            return self::FAILURE;
        }

        $areaArg = $this->argument('area');
        $area = ctype_digit((string) $areaArg)
            ? ConservationArea::find($areaArg)
            : ConservationArea::where('code', strtoupper($areaArg))->first();
        if (! $area) {
            $this->error("Conservation area \"{$areaArg}\" not found.");

            return self::FAILURE;
        }

        if ($card->status === RateCard::ACTIVE && ! $this->option('force')
            && ! $this->confirm("\"{$card->name}\" is ACTIVE: guests are booking at these prices. Regenerate anyway?")) {
            $this->warn('Nothing changed.');

            return self::FAILURE;
        }

        $result = $generator->generate($card->id, $area->id);

        $this->info("Generated {$result['count']} package prices for {$area->code} on \"{$card->name}\".");
        if ($result['changes'] === []) {
            $this->line('No final totals changed.');
        } else {
            $this->line(count($result['changes']).' final total(s) changed:');
            $this->table(
                ['Market', 'Room type id', 'Stay id', 'Occupancy', 'Old', 'New', 'Override kept'],
                array_map(fn ($c) => [
                    $c['market'], $c['rate_room_type_id'], $c['stay_duration_id'], $c['occupancy'],
                    $c['old_total'] ?? '(new)', $c['new_total'], $c['has_override'] ? 'yes' : '',
                ], $result['changes']),
            );
        }

        return self::SUCCESS;
    }
}

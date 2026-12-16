<?php

namespace App\Console\Commands;

use App\Models\AccommodationType;
use App\Services\AvailabilityMatrix;
use App\Services\Occupancy\Forecaster;
use Illuminate\Console\Command;

/**
 * Stores today's occupancy forecast for the coming nights (one row per
 * accommodation type and night), so Occupancy & Forecasting can later
 * compare what was forecast with what happened. Runs daily; running it
 * again on the same day replaces that day's rows.
 */
class OccupancySnapshotCommand extends Command
{
    protected $signature = 'occupancy:snapshot';

    protected $description = 'Store today\'s occupancy forecast so its accuracy can be measured later';

    public function handle(Forecaster $forecaster): int
    {
        $types = AccommodationType::where('is_active', true)->get();
        $rows = $forecaster->snapshot($types, AvailabilityMatrix::today());
        $this->info("{$rows} forecast night(s) stored for {$types->count()} accommodation type(s).");

        return self::SUCCESS;
    }
}

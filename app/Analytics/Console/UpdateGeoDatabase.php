<?php

namespace App\Analytics\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Downloads DB-IP's free "IP to Country Lite" database (CC BY 4.0), used to
 * find each visitor's country. Published monthly; the newest is tried first.
 */
class UpdateGeoDatabase extends Command
{
    protected $signature = 'analytics:geo-update {--if-missing : Only download when there is no database yet}';

    protected $description = 'Download the latest DB-IP country database for website analytics';

    public function handle(): int
    {
        $target = (string) config('analytics.geo.path');
        if ($this->option('if-missing') && is_file($target)) {
            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($target));
        $gz = $target.'.download.gz';
        $tmp = $target.'.download';

        foreach ([now(), now()->subMonthNoOverflow()] as $month) {
            $url = sprintf((string) config('analytics.geo.url'), $month->format('Y-m'));
            try {
                $response = Http::timeout(300)->sink($gz)->get($url);
            } catch (Throwable $e) {
                $this->warn("Could not download {$url}: {$e->getMessage()}");

                continue;
            }
            if (! $response->successful()) {
                $this->line("Not available yet: {$url} ({$response->status()})");

                continue;
            }

            try {
                $this->gunzip($gz, $tmp);
                $reader = new Reader($tmp);
                $built = $reader->metadata()->buildEpoch;
                $reader->close();
            } catch (Throwable $e) {
                @unlink($tmp);
                $this->error("The downloaded file is not a valid database: {$e->getMessage()}");

                continue;
            } finally {
                @unlink($gz);
            }

            rename($tmp, $target);
            $this->info('Country database updated ('.$month->format('F Y').', built '.date('Y-m-d', $built).').');

            return self::SUCCESS;
        }

        $this->error('No country database could be downloaded. Countries show as unknown until it is.');

        return self::FAILURE;
    }

    private function gunzip(string $from, string $to): void
    {
        $in = gzopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (! $in || ! $out) {
            throw new \RuntimeException('Cannot open the downloaded file.');
        }
        while (! gzeof($in)) {
            fwrite($out, gzread($in, 1 << 20));
        }
        gzclose($in);
        fclose($out);
    }
}

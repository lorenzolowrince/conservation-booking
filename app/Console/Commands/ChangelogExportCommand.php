<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Writes the git history as JSON for changelog:sync (docs/system-changelog.md):
 * [{hash, author, date, subject, body, files, insertions, deletions}].
 * Runs wherever there is a .git folder (the developer PC or the server).
 */
class ChangelogExportCommand extends Command
{
    protected $signature = 'changelog:export
                            {--output= : File to write (default: print to the screen)}
                            {--repo= : Git working folder (default: this project)}';

    protected $description = 'Export the git history as JSON for the System Changelog';

    public function handle(): int
    {
        // Arguments as an array, so "%" reaches git untouched (also on Windows).
        $process = new Process(
            ['git', 'log', '--no-merges', '--numstat', '--format=%x1e%H%x1f%an%x1f%aI%x1f%s%x1f%b%x1f'],
            $this->option('repo') ?: base_path(),
            null, null, 120,
        );
        $process->run();
        if (! $process->isSuccessful()) {
            $this->error('git log failed: ' . trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        $commits = self::parse($process->getOutput());
        $json = json_encode($commits, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($file = $this->option('output')) {
            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, $json);
            $this->info(count($commits) . ' commits written to ' . $file);
        } else {
            $this->line($json);
        }

        return self::SUCCESS;
    }

    /** @return list<array{hash:string,author:string,date:string,subject:string,body:string,files:int,insertions:int,deletions:int}> */
    public static function parse(string $output): array
    {
        $commits = [];
        foreach (explode("\x1e", $output) as $record) {
            if (trim($record) === '') {
                continue;
            }
            $fields = explode("\x1f", $record);
            if (count($fields) < 6) {
                continue;
            }
            [$hash, $author, $date, $subject, $body] = $fields;
            $files = $ins = $del = 0;
            foreach (preg_split('/\R/', $fields[5]) as $line) {
                if (preg_match('/^(\d+|-)\t(\d+|-)\t/', $line, $m)) {
                    $files++;
                    $ins += $m[1] === '-' ? 0 : (int) $m[1]; // "-" = binary file
                    $del += $m[2] === '-' ? 0 : (int) $m[2];
                }
            }
            $commits[] = [
                'hash' => trim($hash), 'author' => trim($author), 'date' => trim($date),
                'subject' => trim($subject), 'body' => trim($body),
                'files' => $files, 'insertions' => $ins, 'deletions' => $del,
            ];
        }

        return $commits;
    }
}

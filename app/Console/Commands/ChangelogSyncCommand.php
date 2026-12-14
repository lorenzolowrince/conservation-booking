<?php

namespace App\Console\Commands;

use App\Models\ChangelogEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Upserts the JSON from changelog:export into changelog_entries by commit
 * hash (docs/system-changelog.md). Git facts are refreshed on every sync;
 * what staff changed is kept: a summary is only filled while blank, an
 * edited category and the hidden flag are never overwritten.
 *
 * --deployed stamps deployed_at (and the deploy batch) on rows that are new
 * in this sync, but only when git rows already existed: the very first
 * import is the backfill of the whole history, not a deploy.
 */
class ChangelogSyncCommand extends Command
{
    protected $signature = 'changelog:sync
                            {file : JSON written by changelog:export}
                            {--deployed : Mark new commits as deployed now}
                            {--batch= : Deploy id to store on new rows (default: time + newest hash)}';

    protected $description = 'Sync the System Changelog from exported git history';

    /** Trailer lines removed from the description. */
    private const TRAILER = '/^(changelog(-[a-z]+)?|co-authored-by|signed-off-by)\s*:/i';

    public function handle(): int
    {
        $file = $this->argument('file');
        $commits = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($commits)) {
            $this->error("Cannot read commits from {$file}.");

            return self::FAILURE;
        }

        $hadGitRows = ChangelogEntry::where('source', ChangelogEntry::SOURCE_GIT)->exists();
        $deployedNow = $this->option('deployed') && $hadGitRows;
        $batch = $this->option('batch') ?: now(ChangelogEntry::DISPLAY_TIMEZONE)->format('Ymd-His') . '-' . substr((string) ($commits[0]['hash'] ?? ''), 0, 7);
        $existing = ChangelogEntry::whereNotNull('commit_hash')->get()->keyBy('commit_hash');
        $added = $updated = 0;

        foreach ($commits as $c) {
            $hash = strtolower(trim((string) ($c['hash'] ?? '')));
            if (! preg_match('/^[0-9a-f]{40}$/', $hash)) {
                continue;
            }
            $t = self::parseMessage((string) ($c['subject'] ?? ''), (string) ($c['body'] ?? ''));
            $facts = [
                'title' => mb_substr((string) ($c['subject'] ?? ''), 0, 255) ?: '(no subject)',
                'description' => $t['description'],
                'files_changed' => max(0, (int) ($c['files'] ?? 0)),
                'insertions' => max(0, (int) ($c['insertions'] ?? 0)),
                'deletions' => max(0, (int) ($c['deletions'] ?? 0)),
                'author_name' => mb_substr((string) ($c['author'] ?? ''), 0, 255) ?: null,
                'committed_at' => Carbon::parse((string) $c['date'])->utc(),
            ];

            $row = $existing->get($hash);
            if (! $row) {
                $row = new ChangelogEntry($facts + [
                    'commit_hash' => $hash,
                    'source' => ChangelogEntry::SOURCE_GIT,
                    'summary' => $t['summary'],
                    'category' => $t['category'],
                    'category_edited' => false,
                    'internal' => $t['internal'],
                    'hidden' => $t['internal'], // developer-only commits stay out of the admin view
                    'deployed_at' => $deployedNow ? now() : null,
                    'deploy_batch' => $deployedNow ? $batch : null,
                ]);
                $row->saveQuietly();
                $existing->put($hash, $row);
                $added++;
                continue;
            }

            $row->fill($facts);
            if (! $row->summary && $t['summary']) {
                $row->summary = $t['summary'];
            }
            if (! $row->category_edited) {
                $row->category = $t['category'];
            }
            if ($row->isDirty()) {
                $row->saveQuietly();
                $updated++;
            }
        }

        $this->info("{$added} added, {$updated} updated" . ($deployedNow && $added ? " (deploy {$batch})" : ''));

        return self::SUCCESS;
    }

    /**
     * Trailers and the cleaned-up body of a commit message.
     *
     * @return array{summary: ?string, category: string, internal: bool, description: ?string}
     */
    public static function parseMessage(string $subject, string $body): array
    {
        $summary = $category = null;
        $internal = false;
        $kept = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (preg_match('/^changelog\s*:\s*(.+)$/i', trim($line), $m)) {
                $summary = mb_substr(trim($m[1]), 0, 255);
            } elseif (preg_match('/^changelog-category\s*:\s*(.+)$/i', trim($line), $m)) {
                $category = ChangelogEntry::categoryFrom($m[1]); // an unknown value is ignored
            } elseif (preg_match('/^changelog-audience\s*:\s*(.+)$/i', trim($line), $m)) {
                $internal = strtolower(trim($m[1])) === 'internal';
            }
            if (! preg_match(self::TRAILER, trim($line))) {
                $kept[] = rtrim($line);
            }
        }
        $description = trim(implode("\n", $kept));

        return [
            'summary' => $summary ?: null,
            'category' => $category ?? ChangelogEntry::categorize($subject),
            'internal' => $internal,
            'description' => $description === '' ? null : $description,
        ];
    }
}

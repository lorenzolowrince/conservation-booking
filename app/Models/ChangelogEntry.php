<?php

namespace App\Models;

use App\Services\SystemStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One change to the system (docs/system-changelog.md): a git commit synced
 * by `php artisan changelog:sync`, or an entry added by hand on
 * Admin > System Changelog. Times are stored in UTC and shown in
 * SystemStatus::DISPLAY_TIMEZONE (Malaysia).
 */
class ChangelogEntry extends Model
{
    public const SOURCE_GIT = 'git';
    public const SOURCE_MANUAL = 'manual';

    public const DISPLAY_TIMEZONE = SystemStatus::DISPLAY_TIMEZONE;

    /** key => [label, badge classes], in display order. */
    public const CATEGORIES = [
        'feature' => ['New Feature', 'bg-forest-100 text-forest-800'],
        'improvement' => ['Improvement', 'bg-sky-100 text-sky-800'],
        'bug_fix' => ['Bug Fix', 'bg-red-100 text-red-800'],
        'security' => ['Security', 'bg-purple-100 text-purple-800'],
        'data_ops' => ['Data & Operations', 'bg-amber-100 text-amber-800'],
        'infrastructure' => ['Infrastructure', 'bg-slate-200 text-slate-800'],
        'tests_docs' => ['Tests & Docs', 'bg-gray-100 text-gray-700'],
    ];

    /** Hex colours for the PDF and the chart (same order as CATEGORIES). */
    public const CATEGORY_HEX = [
        'feature' => '#2f6b45', 'improvement' => '#2a7ab0', 'bug_fix' => '#c0392b', 'security' => '#7b4fa3',
        'data_ops' => '#c07a1a', 'infrastructure' => '#55606e', 'tests_docs' => '#9a958a',
    ];

    protected $fillable = [
        'commit_hash', 'committed_at', 'deployed_at', 'deploy_batch', 'title', 'summary', 'description',
        'category', 'category_edited', 'files_changed', 'insertions', 'deletions', 'source',
        'author_name', 'internal', 'hidden',
    ];

    protected $casts = [
        'committed_at' => 'datetime',
        'deployed_at' => 'datetime',
        'category_edited' => 'boolean',
        'internal' => 'boolean',
        'hidden' => 'boolean',
        'files_changed' => 'integer',
        'insertions' => 'integer',
        'deletions' => 'integer',
    ];

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('hidden', false);
    }

    public function isManual(): bool
    {
        return $this->source === self::SOURCE_MANUAL;
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->summary ?: $this->title;
    }

    public function getShortHashAttribute(): ?string
    {
        return $this->commit_hash ? substr($this->commit_hash, 0, 7) : null;
    }

    public function getLocalCommittedAtAttribute(): ?Carbon
    {
        return $this->committed_at?->copy()->timezone(self::DISPLAY_TIMEZONE);
    }

    public function getLocalDeployedAtAttribute(): ?Carbon
    {
        return $this->deployed_at?->copy()->timezone(self::DISPLAY_TIMEZONE);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category][0] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }

    public function getCategoryBadgeAttribute(): string
    {
        return self::CATEGORIES[$this->category][1] ?? 'bg-gray-100 text-gray-700';
    }

    /** Link to the commit on the git host, when CHANGELOG_REPO_URL is set. */
    public function commitUrl(): ?string
    {
        $repo = config('changelog.repo_url');

        return $repo && $this->commit_hash ? $repo . '/commit/' . $this->commit_hash : null;
    }

    /** A category key from a trailer value ("Bug Fix", "bug_fix", "bug fix"), or null. */
    public static function categoryFrom(?string $value): ?string
    {
        $v = strtolower(trim((string) $value));
        if ($v === '') {
            return null;
        }
        foreach (self::CATEGORIES as $key => [$label]) {
            if ($v === $key || $v === strtolower($label) || $v === str_replace('_', ' ', $key)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Best guess of a category from a commit subject. First matching rule
     * wins; the keywords follow this project's commit wording.
     */
    public static function categorize(string $subject): string
    {
        $s = ' ' . strtolower(trim($subject)) . ' ';
        $has = fn (string $pattern) => (bool) preg_match('/' . $pattern . '/', $s);

        return match (true) {
            $has('^ (fix|fixes|fixed|hotfix)\b') || $has('\b(error|errors|bug|bugs|500|crash|crashes|broken)\b') || $has('server error') => 'bug_fix',
            $has('\b(docker|deploy|deploys|deployed|deployment|hosting|hostinger|render\.yaml|cdn|proxy|nginx|htaccess)\b') || $has('php version') => 'infrastructure',
            $has('\b(security|password|passwords|login|log in|permission|permissions|throttle|throttling|captcha|csrf|verification|rbac)\b') => 'security',
            $has('\b(import|imports|backfill|migration|migrations|data|storage|cron|schedule|scheduler|cleanup|clean up|bulk|seed|seeder|backup|backups)\b') => 'data_ops',
            $has('^ (test|tests|docs|doc|readme)\b') => 'tests_docs',
            $has('\b(clearer|better|improve|improves|improved|faster|easier|wording|label|labels|tidy|rename|renamed|move|moved|layout|polish|simplify|simpler)\b')
                && ! $has('\b(add|adds|added|new|create|creates|upload|uploads)\b') => 'improvement',
            default => 'feature',
        };
    }
}

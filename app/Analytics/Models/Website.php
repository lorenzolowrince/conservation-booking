<?php

namespace App\Analytics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A website registered for analytics. The tracking ID is public (it is in
 * the page source): it says which website data belongs to, and is checked
 * against allowed_domains. It is not a secret and grants no access.
 */
class Website extends Model
{
    protected $table = 'analytics_websites';

    protected $fillable = [
        'organisation_id', 'name', 'url', 'description', 'category', 'logo_path', 'owner_user_id',
        'tracking_id', 'allowed_domains', 'timezone', 'is_active', 'is_own_site',
        'settings', 'last_event_at', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'allowed_domains' => 'array',
            'settings' => 'array',
            'is_active' => 'boolean',
            'is_own_site' => 'boolean',
            'last_event_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** TRK- plus 12 random characters (no 0/O/1/I), about 2^60 possibilities. */
    public static function generateTrackingId(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $id = 'TRK-';
            for ($i = 0; $i < 12; $i++) {
                $id .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::query()->where('tracking_id', $id)->exists());

        return $id;
    }

    public function scopeReceiving(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('archived_at');
    }

    /** Is this host one of the website's allowed domains? "*.example.com" allows subdomains. */
    public function allowsHost(?string $host): bool
    {
        $host = strtolower(rtrim((string) $host, '.'));
        if ($host === '') {
            return false;
        }

        foreach ((array) $this->allowed_domains as $domain) {
            $domain = strtolower(trim((string) $domain));
            if ($domain === $host) {
                return true;
            }
            if (str_starts_with($domain, '*.') && str_ends_with($host, substr($domain, 1))) {
                return true;
            }
        }

        return false;
    }

    public const CONSENT_MODES = [
        'ask' => 'Ask first: keep a lasting visitor ID only after the visitor agrees (the site shows a notice)',
        'granted' => 'The website collects consent itself and only loads the script once it has it',
        'none' => 'Never keep a lasting visitor ID (each day counted separately; no notice needed)',
    ];

    /** receiving | quiet (nothing for 2+ days) | waiting (nothing yet) | paused | archived */
    public function status(): string
    {
        return match (true) {
            $this->archived_at !== null => 'archived',
            ! $this->is_active => 'paused',
            $this->last_event_at === null => 'waiting',
            $this->last_event_at->lt(now()->subDays(2)) => 'quiet',
            default => 'receiving',
        };
    }

    public function consentMode(): string
    {
        $mode = $this->setting('consent', 'ask');

        return array_key_exists($mode, self::CONSENT_MODES) ? $mode : 'ask';
    }

    public function retentionMonths(): int
    {
        return (int) $this->setting('retention_months', config('analytics.retention_months'));
    }

    /** The script tag to paste into the website's pages. */
    public function snippet(): string
    {
        $consent = $this->consentMode() === 'ask' ? '' : ' data-consent="'.$this->consentMode().'"';

        return '<script defer src="'.url('a/script.js').'" data-site-id="'.$this->tracking_id.'"'.$consent.'></script>';
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->logo_path) : null;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** Users given access to this website (pivot role: admin | viewer). */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'analytics_website_user')->withPivot('role', 'assigned_by')->withTimestamps();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}

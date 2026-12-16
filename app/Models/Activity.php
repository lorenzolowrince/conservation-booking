<?php

namespace App\Models;

use App\Support\ResponsiveImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An activity or attraction of one conservation area. See docs/activities.md. */
class Activity extends Model
{
    use HasFactory;

    public const UNITS = [
        'person' => 'per person',
        'group' => 'per group',
        'trip' => 'per trip',
        'way' => 'one way',
        'day' => 'per day',
    ];

    protected $fillable = [
        'conservation_area_id', 'name', 'slug', 'description', 'duration_minutes', 'schedule',
        'min_pax', 'max_pax', 'add_on_code', 'price_malaysian', 'price_non_malaysian', 'price_unit',
        'image', 'image_alt', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'price_malaysian' => 'decimal:2',
        'price_non_malaysian' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /** Rate-card add-on prices, per request: [card id => [area id:code => AddOnItem]]. */
    private static array $addOnCache = [];

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** "2 hours", "45 minutes", "1 hour 30 minutes", or null. */
    public function durationLabel(): ?string
    {
        $m = (int) $this->duration_minutes;
        if ($m <= 0) {
            return null;
        }
        if ($m % 1440 === 0) {
            return ($m / 1440) . ' ' . str('day')->plural($m / 1440);
        }
        $h = intdiv($m, 60);
        $r = $m % 60;

        return trim(($h ? $h . ' ' . str('hour')->plural($h) : '') . ($r ? ' ' . $r . ' minutes' : ''));
    }

    public function capacityLabel(): ?string
    {
        return match (true) {
            $this->min_pax && $this->max_pax => "{$this->min_pax}–{$this->max_pax} people",
            (bool) $this->max_pax => "Up to {$this->max_pax} people",
            (bool) $this->min_pax => "Minimum {$this->min_pax} people",
            default => null,
        };
    }

    /** The rate-card add-on this activity is priced from, on the card active on the date. */
    public function addOn($date = null): ?AddOnItem
    {
        if (! $this->add_on_code) {
            return null;
        }
        $card = RateCard::activeOn($date ?? now());
        if (! $card) {
            return null;
        }
        self::$addOnCache[$card->id] ??= AddOnItem::where('rate_card_id', $card->id)->where('is_active', true)->get()
            ->keyBy(fn (AddOnItem $a) => $a->conservation_area_id . ':' . $a->code)->all();

        return self::$addOnCache[$card->id][$this->conservation_area_id . ':' . $this->add_on_code] ?? null;
    }

    /**
     * The price shown to visitors: from the linked rate-card add-on when there
     * is one on today's card, else the activity's own price.
     *
     * @return array{malaysian: ?float, non_malaysian: ?float, unit: ?string, from_rate_card: bool}|null
     */
    public function price($date = null): ?array
    {
        if ($addOn = $this->addOn($date)) {
            return [
                'malaysian' => (float) $addOn->malaysian_rate,
                'non_malaysian' => (float) $addOn->non_malaysian_rate,
                'unit' => self::UNITS[$addOn->unit === 'pax' ? 'person' : $addOn->unit] ?? $addOn->unit,
                'from_rate_card' => true,
            ];
        }
        if ($this->price_malaysian === null && $this->price_non_malaysian === null) {
            return null;
        }

        return [
            'malaysian' => $this->price_malaysian !== null ? (float) $this->price_malaysian : null,
            'non_malaysian' => $this->price_non_malaysian !== null ? (float) $this->price_non_malaysian : null,
            'unit' => self::UNITS[$this->price_unit] ?? null,
            'from_rate_card' => false,
        ];
    }

    public function imageUrl(int $width = 1280): ?string
    {
        if (! $this->image) {
            return null;
        }

        return ResponsiveImage::isKey($this->image) ? ResponsiveImage::url($this->image, $width) : asset('storage/' . $this->image);
    }

    public function imageSrcset(): ?string
    {
        return $this->image && ResponsiveImage::isKey($this->image) ? ResponsiveImage::srcset($this->image) : null;
    }

    public static function flushPriceCache(): void
    {
        self::$addOnCache = [];
    }
}

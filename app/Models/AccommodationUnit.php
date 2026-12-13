<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A named room (or tent, bed, chalet) of an accommodation type. */
class AccommodationUnit extends Model
{
    protected $fillable = ['accommodation_type_id', 'conservation_area_id', 'name', 'notes', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        // The area always follows the accommodation type.
        static::saving(function (AccommodationUnit $unit) {
            if ($unit->isDirty('accommodation_type_id') || ! $unit->conservation_area_id) {
                $unit->conservation_area_id = AccommodationType::whereKey($unit->accommodation_type_id)->value('conservation_area_id');
            }
        });
    }

    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'booking_rooms')->withPivot('assigned_by')->withTimestamps();
    }
}

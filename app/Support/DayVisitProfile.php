<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * The extra questions a guest answers when booking a Day Visit: a visitor
 * profile and activity preferences. One definition drives the booking form,
 * validation, the admin booking page and the CSV export.
 *
 * Booking ID, booking date, visit date and the numbers of adults and children
 * are not here: they come from the booking itself (booking_ref, created_at,
 * check_in_date, num_adults, num_children).
 */
class DayVisitProfile
{
    private const YES_NO = ['yes' => 'Yes', 'no' => 'No'];

    /**
     * key => [label, type (text|select|choice), options|null, required, section].
     * Sections: profile, activity.
     */
    public const FIELDS = [
        'country' => ['Country', 'text', null, true, 'profile'],
        'state_region' => ['State / Region', 'text', null, true, 'profile'],
        'age_group' => ['Age group', 'select', [
            'under_18' => 'Under 18', '18_30' => '18–30', '31_45' => '31–45', '46_60' => '46–60', 'over_60' => 'Over 60',
        ], true, 'profile'],
        'visitor_type' => ['First-time or repeat visitor', 'choice', [
            'first_time' => 'First-time', 'repeat' => 'Repeat visitor',
        ], true, 'profile'],
        'residency' => ['Residency', 'choice', [
            'local' => 'Local', 'domestic' => 'Domestic', 'international' => 'International',
        ], true, 'profile'],
        'heard_from' => ['How did you hear about this area?', 'select', [
            'social_media' => 'Social media', 'friend' => 'Friend', 'website' => 'Website', 'agent' => 'Agent',
        ], true, 'profile'],
        'preferred_contact' => ['Preferred communication', 'choice', [
            'email' => 'Email', 'whatsapp' => 'WhatsApp',
        ], false, 'profile'],
        'visit_purpose' => ['Visit purpose', 'select', [
            'wildlife_observation' => 'Wildlife observation',
            'birdwatching' => 'Birdwatching',
            'photography' => 'Photography',
            'jungle_trekking' => 'Jungle trekking',
            'nature_experience' => 'Nature / rainforest experience',
            'research_education' => 'Research / education',
            'family_experience' => 'Family experience',
            'adventure' => 'Adventure',
            'sightseeing' => 'General sightseeing',
            'conservation_interest' => 'Conservation interest',
            'other' => 'Other',
        ], false, 'profile'],
        'primary_purpose' => ['Primary purpose of visit', 'text', null, true, 'profile'],

        'preferred_activity' => ['Preferred activity', 'select', [
            'wildlife' => 'Wildlife', 'birding' => 'Birding', 'trekking' => 'Trekking',
            'photography' => 'Photography', 'interpretation' => 'Interpretation',
        ], false, 'activity'],
        'special_interest' => ['Special interest', 'select', [
            'birds' => 'Birds', 'mammals' => 'Mammals', 'plants' => 'Plants', 'photography' => 'Photography',
        ], false, 'activity'],
        'morning_activity' => ['Morning activity', 'choice', self::YES_NO, false, 'activity'],
        'afternoon_activity' => ['Afternoon activity', 'choice', self::YES_NO, false, 'activity'],
        'night_activity' => ['Night activity', 'choice', self::YES_NO, false, 'activity'],
        'private_guide' => ['Private guide requested', 'choice', self::YES_NO, false, 'activity'],
        'transfer' => ['Transfer requested', 'choice', self::YES_NO, false, 'activity'],
        'preferred_duration' => ['Preferred duration', 'choice', [
            '2h' => '2 hours', '4h' => '4 hours', 'full_day' => 'Full day',
        ], false, 'activity'],
        'activity_flexibility' => ['Activity flexibility', 'choice', [
            'fixed' => 'Fixed', 'flexible' => 'Flexible',
        ], false, 'activity'],
    ];

    /** Short hints shown under a field on the booking form. */
    public const HINTS = [
        'country' => 'Where you live.',
        'age_group' => 'Of the lead booker.',
        'residency' => 'Local: Sabah. Domestic: elsewhere in Malaysia. International: outside Malaysia.',
        'primary_purpose' => 'In a few words, e.g. "See orangutans in the wild".',
    ];

    public static function fields(?string $section = null): array
    {
        return $section === null
            ? self::FIELDS
            : array_filter(self::FIELDS, fn ($f) => $f[4] === $section);
    }

    /**
     * Validation rules, for day visits only. Other booking types never store a
     * profile (BookingCreationService drops it), so it is not validated there.
     */
    public static function rules(?string $bookingType): array
    {
        if ($bookingType !== 'day_trip') {
            return [];
        }

        $rules = ['visit_profile' => 'nullable|array'];
        foreach (self::FIELDS as $key => [$label, $type, $options, $required]) {
            $rules["visit_profile.$key"] = array_filter([
                $required ? 'required' : 'nullable',
                $type === 'text' ? 'string' : null,
                $type === 'text' ? 'max:' . ($key === 'primary_purpose' ? 255 : 100) : null,
                $options ? Rule::in(array_keys($options)) : null,
            ]);
        }

        return $rules;
    }

    /** Names in validation messages, where the form label does not read well in a sentence. */
    private const MESSAGE_NAMES = [
        'visitor_type' => 'first-time or repeat visit',
        'heard_from' => 'where you heard about this area',
    ];

    /** Validation messages use the field labels, not "visit profile.age group". */
    public static function attributes(): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $f) {
            $out["visit_profile.$key"] = self::MESSAGE_NAMES[$key] ?? mb_strtolower($f[0]);
        }

        return $out;
    }

    /** Only known keys, trimmed, blanks dropped. */
    public static function clean(?array $input): ?array
    {
        if (! $input) {
            return null;
        }
        $out = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $v = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : null;
            if ($v !== null && $v !== '') {
                $out[$key] = $v;
            }
        }

        return $out ?: null;
    }

    /** Readable answer for one field, or null when not answered. */
    public static function display(?array $profile, string $key): ?string
    {
        $value = $profile[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        $options = self::FIELDS[$key][2] ?? null;

        return $options[$value] ?? $value;
    }

    /** label => answer for every answered field of a section, in form order. */
    public static function answers(?array $profile, ?string $section = null): array
    {
        $out = [];
        foreach (self::fields($section) as $key => $f) {
            if (($text = self::display($profile, $key)) !== null) {
                $out[$f[0]] = $text;
            }
        }

        return $out;
    }
}

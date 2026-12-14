<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * The extra questions a guest answers when booking a Day Visit. One definition
 * drives the booking form, validation, the admin booking page and the CSV export.
 *
 * Asked once only:
 * - Booking ID, booking date, visit date, adults, children and group size come
 *   from the booking itself (booking_ref, created_at, check_in_date,
 *   num_adults, num_children).
 * - Residency is not asked: it follows from country and state (derived()).
 * - Visit purpose is one question; "Other" asks for a description.
 */
class DayVisitProfile
{
    private const YES_NO = ['yes' => 'Yes', 'no' => 'No'];

    public const RESIDENCY = ['local' => 'Local', 'domestic' => 'Domestic', 'international' => 'International'];

    /**
     * key => [label, type, options|null, required, section].
     * Types: text, select, choice, country, state (dropdown for Malaysia, text
     * elsewhere), derived (worked out, not asked).
     * Sections: contact (with the lead booker's details), profile, activity.
     */
    public const FIELDS = [
        'country' => ['Country of residence', 'country', null, true, 'contact'],
        'state_region' => ['State / Region', 'state', null, true, 'contact'],
        'preferred_contact' => ['Preferred communication', 'choice', [
            'email' => 'Email', 'whatsapp' => 'WhatsApp',
        ], false, 'contact'],
        'residency' => ['Residency', 'derived', self::RESIDENCY, false, 'contact'],

        'age_group' => ['Age group', 'select', [
            'under_18' => 'Under 18', '18_30' => '18–30', '31_45' => '31–45', '46_60' => '46–60', 'over_60' => 'Over 60',
        ], true, 'profile'],
        'visitor_type' => ['First-time or repeat visitor', 'choice', [
            'first_time' => 'First-time', 'repeat' => 'Repeat visitor',
        ], true, 'profile'],
        'heard_from' => ['How did you hear about this area?', 'select', [
            'social_media' => 'Social media', 'friend' => 'Friend', 'website' => 'Website', 'agent' => 'Agent',
        ], true, 'profile'],
        'visit_purpose' => ['Main purpose of visit', 'select', [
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
        ], true, 'profile'],
        'purpose_other' => ['Other purpose', 'text', null, false, 'profile'],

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
        'country' => 'Where you live, which may differ from your nationality.',
        'age_group' => 'Of the lead booker.',
    ];

    /** Names in validation messages, where the form label does not read well in a sentence. */
    private const MESSAGE_NAMES = [
        'country' => 'country of residence',
        'visitor_type' => 'first-time or repeat visit',
        'heard_from' => 'where you heard about this area',
        'purpose_other' => 'description of your purpose',
    ];

    public static function fields(?string $section = null): array
    {
        return $section === null
            ? self::FIELDS
            : array_filter(self::FIELDS, fn ($f) => $f[4] === $section);
    }

    /** Fields the guest fills in (not derived), for a section. */
    public static function asked(string $section): array
    {
        return array_filter(self::fields($section), fn ($f) => $f[1] !== 'derived');
    }

    /**
     * Validation rules, for day visits only. Other booking types never store a
     * profile (BookingCreationService drops it), so it is not validated there.
     */
    public static function rules(?string $bookingType, mixed $profile = null): array
    {
        if ($bookingType !== 'day_trip') {
            return [];
        }
        $inMalaysia = is_array($profile) && ($profile['country'] ?? null) === Countries::MALAYSIA;

        $rules = ['visit_profile' => 'nullable|array'];
        foreach (self::FIELDS as $key => [$label, $type, $options, $required]) {
            $rules["visit_profile.$key"] = match ($type) {
                'derived' => [],
                'country' => ['required', Rule::in(array_keys(Countries::all()))],
                'state' => $inMalaysia
                    ? ['required', Rule::in(Countries::MALAYSIAN_STATES)]
                    : ['required', 'string', 'max:100'],
                'text' => [$key === 'purpose_other' ? 'required_if:visit_profile.visit_purpose,other' : ($required ? 'required' : 'nullable'),
                    'nullable', 'string', 'max:255'],
                default => [$required ? 'required' : 'nullable', Rule::in(array_keys($options))],
            };
        }

        return array_filter($rules);
    }

    /** Validation messages use the field labels, not "visit profile.age group". */
    public static function attributes(): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $f) {
            $out["visit_profile.$key"] = self::MESSAGE_NAMES[$key] ?? mb_strtolower($f[0]);
        }

        return $out;
    }

    public static function messages(): array
    {
        return ['visit_profile.purpose_other.required_if' => 'Please describe the purpose of your visit.'];
    }

    /** Residency from where the guest lives: Sabah is local, the rest of Malaysia domestic. */
    public static function residency(?string $country, ?string $state): ?string
    {
        if (! $country) {
            return null;
        }
        if ($country !== Countries::MALAYSIA) {
            return 'international';
        }

        return mb_strtolower(trim((string) $state)) === 'sabah' ? 'local' : 'domestic';
    }

    /** Only known keys, trimmed, blanks dropped; derived answers worked out here. */
    public static function clean(?array $input): ?array
    {
        if (! $input) {
            return null;
        }
        $out = [];
        foreach (self::FIELDS as $key => $f) {
            if ($f[1] === 'derived') {
                continue;
            }
            $v = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : null;
            if ($v !== null && $v !== '') {
                $out[$key] = $v;
            }
        }
        if (($out['visit_purpose'] ?? null) !== 'other') {
            unset($out['purpose_other']);
        }
        if ($residency = self::residency($out['country'] ?? null, $out['state_region'] ?? null)) {
            $out['residency'] = $residency;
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
        if (self::FIELDS[$key][1] === 'country') {
            return Countries::name($value);
        }
        $options = self::FIELDS[$key][2] ?? null;

        return $options[$value] ?? $value;
    }

    /** label => answer for every answered field of the given sections, in form order. */
    public static function answers(?array $profile, string ...$sections): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $f) {
            if (($sections === [] || in_array($f[4], $sections, true)) && ($text = self::display($profile, $key)) !== null) {
                $out[$f[0]] = $text;
            }
        }

        return $out;
    }
}

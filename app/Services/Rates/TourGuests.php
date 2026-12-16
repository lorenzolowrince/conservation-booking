<?php

namespace App\Services\Rates;

use App\Models\CustomisedVisitorType;
use App\Models\VisitorCategory;
use App\Support\Countries;
use App\Support\CustomisedTour;
use App\Support\GuestId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The guest list of a customised tour (docs/customised-tours.md). Each guest
 * gives a full name, Local (MyKad / MyKid) or International (passport), and a
 * visitor type. From a MyKad the date of birth and gender are read from the
 * number; passport holders give them. The age on the arrival date and
 * Local / International decide the visitor category (CAT A-F).
 *
 * Input, as sent by the form: tour[guests][n] = name, origin (LOCAL|INTL),
 * id_no, nationality (country code, INTL), dob (Y-m-d, INTL), gender (M|F,
 * INTL), type (visitor type id), document (upload token, see GuestDocuments).
 */
class TourGuests
{
    public const MAX = 200;

    /**
     * Every guest, checked. Throws one ValidationException listing every
     * problem, keyed tour.guests.<n>.<field>.
     *
     * @return Collection<int, array{index: int, name: string, origin: string, id_type: string, id_no: string,
     *     nationality: string, dob: Carbon, gender: string, age: int, adult: bool, international: bool,
     *     category: VisitorCategory, type: CustomisedVisitorType, document: ?string}>
     */
    public static function read(array $tour, Carbon $arrival): Collection
    {
        $rows = array_values(array_filter((array) ($tour['guests'] ?? []), 'is_array'));
        if ($rows === []) {
            throw ValidationException::withMessages(['tour.guests' => 'Add every guest in your group, with their MyKad or passport details.']);
        }
        if (count($rows) > self::MAX) {
            throw ValidationException::withMessages(['tour.guests' => 'A customised tour is for up to '.self::MAX.' guests. For a larger group, please contact us.']);
        }

        $categories = VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->get()->keyBy('code');
        $types = CustomisedVisitorType::active()->get()->keyBy('id');
        $countries = Countries::all();
        $today = Carbon::today();
        $errors = [];
        $guests = collect();
        $seen = [];

        foreach ($rows as $i => $row) {
            $key = "tour.guests.$i";
            $err = function (string $field, string $message) use (&$errors, $key) {
                $errors["$key.$field"] ??= $message;
            };
            $name = trim(preg_replace('/\s+/', ' ', (string) ($row['name'] ?? '')));
            if ($name === '') {
                $err('name', 'Enter the full name.');
            } elseif (mb_strlen($name) > 120) {
                $err('name', 'Please keep the name under 120 characters.');
            }

            $origin = ($row['origin'] ?? '') === 'INTL' ? 'INTL' : (($row['origin'] ?? '') === 'LOCAL' ? 'LOCAL' : null);
            $dob = $gender = $idNo = $nationality = null;
            if ($origin === null) {
                $err('origin', 'Choose Local or International.');
            } elseif ($origin === 'LOCAL') {
                $id = GuestId::myKad($row['id_no'] ?? '', $today);
                if (! $id) {
                    $err('id_no', 'Enter a valid 12-digit MyKad / MyKid number, e.g. 080312-12-1234.');
                } else {
                    [$idNo, $dob, $gender, $nationality] = [$id['number'], $id['dob'], $id['gender'], Countries::MALAYSIA];
                }
            } else {
                $idNo = GuestId::passport($row['id_no'] ?? '');
                if (strlen($idNo) < 5 || strlen($idNo) > 20) {
                    $err('id_no', 'Enter the passport number (5 to 20 letters and digits).');
                }
                // The country's code, or its name as listed on the form.
                $given = trim((string) ($row['nationality'] ?? ''));
                $nationality = isset($countries[strtoupper($given)]) ? strtoupper($given)
                    : (array_search(mb_strtolower($given), array_map('mb_strtolower', $countries), true) ?: '');
                if (! isset($countries[$nationality])) {
                    $err('nationality', 'Choose the nationality on the passport.');
                } elseif ($nationality === Countries::MALAYSIA) {
                    $err('nationality', 'Malaysians: choose Local and enter the MyKad / MyKid number.');
                }
                try {
                    $dob = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($row['dob'] ?? '')) ? Carbon::createFromFormat('Y-m-d', $row['dob'])->startOfDay() : null;
                } catch (\Throwable) {
                    $dob = null;
                }
                if (! $dob || $dob->gt($today) || $dob->lt($today->copy()->subYears(120))) {
                    $err('dob', 'Enter the date of birth.');
                    $dob = null;
                }
                $gender = in_array($row['gender'] ?? null, ['M', 'F'], true) ? $row['gender'] : null;
                if (! $gender) {
                    $err('gender', 'Choose male or female.');
                }
            }
            if ($idNo && isset($seen[$idNo])) {
                $err('id_no', 'This number is already used by guest '.($seen[$idNo] + 1).'.');
            }
            if ($idNo) {
                $seen[$idNo] ??= $i;
            }

            $type = $types->get((int) ($row['type'] ?? 0));
            if (! $type) {
                $err('type', 'Choose the visitor type.');
            }

            if (! $dob || ! $origin || ! $type || isset($errors["$key.name"]) || isset($errors["$key.id_no"]) || isset($errors["$key.nationality"]) || ! $gender) {
                continue;
            }
            $age = GuestId::ageOn($dob, $arrival);
            $international = $origin === 'INTL';
            $category = $categories->get(CustomisedTour::categoryCodeFor($international, $age));
            if (! $category) {
                $err('id_no', 'No visitor category is set up for this guest. Please contact us.');

                continue;
            }
            $guests->push([
                'index' => $i, 'name' => $name, 'origin' => $origin, 'id_type' => $international ? 'PASSPORT' : 'MYKAD',
                'id_no' => $idNo, 'nationality' => $nationality, 'dob' => $dob, 'gender' => $gender, 'age' => $age,
                'adult' => $age >= CustomisedTour::ADULT_AGE, 'international' => $international,
                'category' => $category, 'type' => $type,
                'document' => is_string($row['document'] ?? null) && $row['document'] !== '' ? $row['document'] : null,
                // Accommodation item id ('' = none); null when the form did not send one.
                'stay' => array_key_exists('stay', $row) && is_scalar($row['stay']) ? (string) $row['stay'] : null,
            ]);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $guests;
    }

    /**
     * Adults and children for the bookings table, before the form is checked
     * (guests whose age cannot be read yet are left out).
     *
     * @return array{num_adults: int, num_children: int}|null
     */
    public static function counts(array $input): ?array
    {
        $rows = $input['tour']['guests'] ?? null;
        if (! is_array($rows) || empty($input['check_in_date']) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $input['check_in_date'])) {
            return null;
        }
        $arrival = Carbon::parse($input['check_in_date'])->startOfDay();
        $adults = $children = 0;
        foreach (array_slice(array_filter($rows, 'is_array'), 0, self::MAX) as $row) {
            $dob = ($row['origin'] ?? '') === 'LOCAL'
                ? GuestId::myKad($row['id_no'] ?? '')['dob'] ?? null
                : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($row['dob'] ?? '')) ? rescue(fn () => Carbon::parse($row['dob']), null, false) : null);
            if (! $dob) {
                $adults++; // counted until its details are fixed

                continue;
            }
            GuestId::ageOn($dob, $arrival) >= CustomisedTour::ADULT_AGE ? $adults++ : $children++;
        }

        return ['num_adults' => $adults, 'num_children' => $children];
    }

    /** Head counts for the summary: adults, children, male, female, local, international, by category and by type. */
    public static function summary(Collection $guests): array
    {
        return [
            'total' => $guests->count(),
            'adults' => $guests->where('adult', true)->count(),
            'children' => $guests->where('adult', false)->count(),
            'male' => $guests->where('gender', 'M')->count(),
            'female' => $guests->where('gender', 'F')->count(),
            'local' => $guests->where('international', false)->count(),
            'international' => $guests->where('international', true)->count(),
            'categories' => $guests->groupBy(fn ($g) => $g['category']->name)->map->count()->sortKeys()->all(),
            'types' => $guests->groupBy(fn ($g) => $g['type']->name)->map->count()->all(),
        ];
    }
}

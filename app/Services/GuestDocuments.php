<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingGuest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Copies of the guests' MyKad / passport on a customised tour
 * (docs/customised-tours.md). The booking form uploads each copy as soon as it
 * is chosen (a group can have 200 guests; one form post takes at most 20
 * files), into a pending folder, and gets a token back. Only the browser
 * session that uploaded a file can use its token. When the booking is made
 * the files move to the booking's folder. Pending files not used within a
 * day are deleted (guests:prune-documents).
 *
 * Files are on the private "local" disk, outside the web folder, and open only
 * for staff who can see the booking (Admin\BookingGuestController).
 */
class GuestDocuments
{
    public const DISK = 'local';
    public const DIR = 'guest-documents';
    public const PENDING = 'guest-documents/pending';
    private const SESSION = 'guest_document_tokens';

    public static function maxKb(): int
    {
        return (int) config('payment.receipt_max_kb', 5120) * 2; // phone photos are large
    }

    /** Save an upload from the booking form; returns its token. */
    public function stage(UploadedFile $file): string
    {
        $mime = ReceiptStore::detectType($file);
        if (! $mime) {
            throw ValidationException::withMessages(['document' => 'Please upload a JPG, PNG or PDF file. This file is not one of those.']);
        }
        $token = Str::random(40).'.'.ReceiptStore::TYPES[$mime];
        if (! Storage::disk(self::DISK)->putFileAs(self::PENDING, $file, $token)) {
            throw ValidationException::withMessages(['document' => 'The file could not be saved. Please try again.']);
        }
        $tokens = session()->get(self::SESSION, []);
        $tokens[] = $token;
        session()->put(self::SESSION, array_slice($tokens, -(\App\Services\Rates\TourGuests::MAX * 2)));

        return $token;
    }

    /** Whether this browser uploaded the file and it is still waiting. */
    public function isStaged(?string $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}\.(jpg|png|pdf)$/', $token)
            && in_array($token, session()->get(self::SESSION, []), true)
            && Storage::disk(self::DISK)->exists(self::PENDING.'/'.$token);
    }

    /** Every guest needs a copy of their MyKad / passport, uploaded from this browser. */
    public function assertEveryGuestHasOne(Collection $guests): void
    {
        $errors = [];
        foreach ($guests as $g) {
            if (! $this->isStaged($g['document'])) {
                $errors["tour.guests.{$g['index']}.document"] = 'Upload a copy of the '.($g['international'] ? 'passport' : 'MyKad / MyKid').' for '.$g['name'].'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Save the guest list on the booking, moving each document into the
     * booking's folder. Call inside the booking's transaction: the pending
     * files are removed once it commits.
     */
    public function saveGuests(Booking $booking, Collection $guests): void
    {
        $disk = Storage::disk(self::DISK);
        $moved = [];
        foreach ($guests->values() as $n => $g) {
            $file = null;
            if ($g['document'] && $disk->exists(self::PENDING.'/'.$g['document'])) {
                $file = $booking->booking_ref.'/'.($n + 1).'-'.Str::random(12).'.'.pathinfo($g['document'], PATHINFO_EXTENSION);
                $disk->copy(self::PENDING.'/'.$g['document'], self::DIR.'/'.$file);
                $moved[] = $g['document'];
            }
            $booking->guests()->create([
                'full_name' => $g['name'],
                'origin' => $g['origin'],
                'id_type' => $g['id_type'],
                'ic_passport' => $g['id_no'],
                'nationality' => $g['nationality'],
                'date_of_birth' => $g['dob']->toDateString(),
                'gender' => $g['gender'],
                'age' => $g['age'],
                'type' => $g['adult'] ? 'adult' : 'child',
                'visitor_category_id' => $g['category']->id,
                'customised_visitor_type_id' => $g['type']->id,
                'document_file' => $file,
                'sort_order' => $n,
                'accommodation' => $g['stay_name'] ?? null,
            ]);
        }
        DB::afterCommit(function () use ($moved, $disk) {
            foreach ($moved as $token) {
                $disk->delete(self::PENDING.'/'.$token);
            }
            session()->put(self::SESSION, array_values(array_diff(session()->get(self::SESSION, []), $moved)));
        });
    }

    public function path(BookingGuest $guest): ?string
    {
        $file = $guest->document_file;

        return $file && Storage::disk(self::DISK)->exists(self::DIR.'/'.$file) ? Storage::disk(self::DISK)->path(self::DIR.'/'.$file) : null;
    }

    /** Delete pending uploads older than $hours. Returns how many. */
    public function prune(int $hours = 24): int
    {
        $disk = Storage::disk(self::DISK);
        $cutoff = now()->subHours($hours)->getTimestamp();
        $deleted = 0;
        foreach ($disk->files(self::PENDING) as $file) {
            try {
                if ($disk->lastModified($file) < $cutoff && $disk->delete($file)) {
                    $deleted++;
                }
            } catch (\Throwable $e) {
                Log::warning("Pending guest document {$file} could not be deleted: ".$e->getMessage());
            }
        }

        return $deleted;
    }
}

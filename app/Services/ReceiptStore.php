<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Proof of payment for a booking (docs/rooms-and-payments.md). Files are kept
 * on the private "local" disk (storage/app/private/receipts), outside the
 * public web folder, and are served only to signed-in staff by
 * Admin\BookingReceiptController. The type is taken from the file's content
 * (magic bytes), never from its name or the browser's claim.
 */
class ReceiptStore
{
    public const DISK = 'local';
    public const DIR = 'receipts';

    /** Content type => extension of the files accepted. */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /** Validation rules for the file field (size and presence); the type is checked by detectType(). */
    public static function rules(): array
    {
        return ['required', 'file', 'max:' . (int) config('payment.receipt_max_kb', 5120)];
    }

    /** The real type of the file, from its content, or null when it is not a JPG, PNG or PDF. */
    public static function detectType(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        if (! isset(self::TYPES[$mime])) {
            return null;
        }

        // finfo is backed up by the signature itself.
        $head = (string) file_get_contents($path, false, null, 0, 8);
        $signatureOk = match ($mime) {
            'image/jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'image/png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'application/pdf' => str_starts_with($head, '%PDF-'),
        };

        return $signatureOk ? $mime : null;
    }

    /**
     * Save the file as <REF>_<timestamp>.<ext>, point the booking at it, then
     * delete the receipt it replaces. $byStaff: uploaded in the admin panel
     * (for example a receipt the guest sent by WhatsApp).
     */
    public function store(Booking $booking, UploadedFile $file, bool $byStaff = false, string $field = 'receipt'): void
    {
        $mime = self::detectType($file);
        if (! $mime) {
            throw ValidationException::withMessages([$field => 'Please upload a JPG, PNG or PDF file. This file is not one of those.']);
        }

        $stamp = now()->format('YmdHis');
        $base = $booking->booking_ref . '_' . $stamp;
        $name = $base . '.' . self::TYPES[$mime];
        for ($i = 2; Storage::disk(self::DISK)->exists(self::DIR . '/' . $name); $i++) {
            $name = "{$base}-{$i}." . self::TYPES[$mime];
        }

        if (! Storage::disk(self::DISK)->putFileAs(self::DIR, $file, $name)) {
            throw ValidationException::withMessages([$field => 'The file could not be saved. Please try again.']);
        }

        $old = DB::transaction(function () use ($booking, $name) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $old = $locked->receipt_file;
            $locked->forceFill(['receipt_file' => $name, 'receipt_uploaded_at' => now(), 'receipt_checked_at' => null])->save();
            $booking->setRawAttributes($locked->getAttributes(), true);

            return $old;
        });

        if ($old && $old !== $name) {
            $this->deleteFile($old);
        }

        ActivityLog::record(ActivityLog::ACTION_RECEIPT_UPLOADED, $booking,
            ($old ? 'Payment receipt replaced' : 'Payment receipt uploaded') . " for {$booking->booking_ref}"
            . ($byStaff ? ' by staff.' : ' by the guest.'),
            changes: ['from' => $old, 'to' => $name, 'type' => $mime, 'size' => $file->getSize(), 'by' => $byStaff ? 'staff' : 'guest']);
    }

    /** Take the receipt off the booking and delete the file. */
    public function remove(Booking $booking, ?string $reason = null): void
    {
        $old = $booking->receipt_file;
        if (! $old) {
            return;
        }
        $booking->forceFill(['receipt_file' => null, 'receipt_uploaded_at' => null, 'receipt_checked_at' => null])->save();
        $this->deleteFile($old);

        ActivityLog::record(ActivityLog::ACTION_RECEIPT_REMOVED, $booking,
            "Payment receipt removed from {$booking->booking_ref}.",
            changes: ['from' => $old, 'to' => null], reason: $reason);
    }

    public function path(Booking $booking): ?string
    {
        $file = $booking->receipt_file;

        return $file && Storage::disk(self::DISK)->exists(self::DIR . '/' . $file)
            ? Storage::disk(self::DISK)->path(self::DIR . '/' . $file)
            : null;
    }

    public static function isImage(?string $file): bool
    {
        return (bool) preg_match('/\.(jpe?g|png)$/i', (string) $file);
    }

    private function deleteFile(string $name): void
    {
        try {
            Storage::disk(self::DISK)->delete(self::DIR . '/' . basename($name));
        } catch (\Throwable $e) {
            Log::warning("Old receipt {$name} could not be deleted: " . $e->getMessage());
        }
    }
}

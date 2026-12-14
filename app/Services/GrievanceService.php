<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Grievance;
use App\Models\GrievanceAttachment;
use App\Models\GrievanceUpdate;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Grievance & Complaints (docs/grievances.md): registering a complaint with
 * its attachments, and every change staff make to it. Each change is written
 * to grievance_updates (the complaint's history) and to the audit log; emails
 * go through GrievanceMailer, whose failures never undo the change.
 */
class GrievanceService
{
    public const DISK = 'local';            // storage/app/private: never served directly
    public const DIR = 'grievances';
    public const MAX_FILES = 5;
    public const MAX_KB = 5120;

    public function __construct(private GrievanceMailer $mailer)
    {
    }

    /**
     * Register a complaint. $data is validated input; $files are checked
     * UploadedFiles (see GrievanceController). Returns the saved complaint.
     */
    public function submit(array $data, array $files, ?User $user): Grievance
    {
        $booking = filled($data['booking_ref'] ?? null) ? Booking::where('booking_ref', $data['booking_ref'])->first() : null;

        $grievance = null;
        $stored = [];
        for ($attempt = 1; ; $attempt++) {
            try {
                $grievance = DB::transaction(function () use ($data, $files, $user, $booking, &$stored) {
                    $grievance = Grievance::create([
                        'reference' => Grievance::nextReference(),
                        'user_id' => $user?->id,
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'phone' => $data['phone'],
                        'category' => $data['category'],
                        'conservation_area_id' => $data['conservation_area_id'] ?? null,
                        'booking_ref' => $data['booking_ref'] ?? null,
                        'booking_id' => $booking?->id,
                        'visit_date' => $data['visit_date'] ?? null,
                        'subject' => $data['subject'],
                        'description' => $data['description'],
                        'expected_resolution' => $data['expected_resolution'] ?? null,
                        'status' => Grievance::SUBMITTED,
                        'priority' => 'normal',
                    ]);

                    foreach ($files as $file) {
                        $stored[] = $this->storeAttachment($grievance, $file);
                    }

                    GrievanceUpdate::create([
                        'grievance_id' => $grievance->id, 'type' => GrievanceUpdate::STATUS,
                        'to_value' => Grievance::SUBMITTED, 'body' => 'Complaint submitted from the website.',
                    ]);
                    ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_RECEIVED, $grievance,
                        "Complaint {$grievance->reference} received from the website: {$grievance->category_label}.");

                    return $grievance;
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                // Two complaints took the same reference at once: take the next one.
                $this->deleteFiles($stored);
                $stored = [];
                if ($attempt >= 5) {
                    throw $e;
                }
            } catch (\Throwable $e) {
                $this->deleteFiles($stored);
                throw $e;
            }
        }

        $this->mailer->received($grievance);

        return $grievance;
    }

    /** Move a complaint to another status, optionally with a message to the complainant. */
    public function changeStatus(Grievance $grievance, User $by, string $status, ?string $message, bool $notify): void
    {
        $from = $grievance->status;
        if ($from === $status) {
            return;
        }

        DB::transaction(function () use ($grievance, $by, $status, $from, $message) {
            $grievance->status = $status;
            if ($status === Grievance::CLOSED) {
                $grievance->closed_at = now();
            } elseif ($from === Grievance::CLOSED) {
                $grievance->closed_at = null;
            }
            $grievance->save();

            GrievanceUpdate::create([
                'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::STATUS,
                'from_value' => $from, 'to_value' => $status,
            ]);
            if (filled($message)) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::RESPONSE,
                    'body' => $message, 'internal' => false,
                ]);
            }
            ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_UPDATED, $grievance,
                "Complaint {$grievance->reference}: status ".(Grievance::STATUSES[$from] ?? $from).' → '.$grievance->status_label.'.',
                ['status' => ['from' => $from, 'to' => $status]]);
        });

        if ($notify) {
            $this->mailer->statusChanged($grievance, filled($message) ? $message : null);
        }
    }

    /** Assign (or reassign) the responsible officer, department, area and priority. */
    public function assign(Grievance $grievance, User $by, array $data): bool
    {
        $officer = isset($data['assigned_to']) ? User::find($data['assigned_to']) : null;
        $before = $grievance->only(['assigned_to', 'assigned_department', 'conservation_area_id', 'priority']);

        $grievance->fill([
            'assigned_to' => $officer?->id,
            'assigned_department' => $data['assigned_department'] ?? null,
            'conservation_area_id' => $data['conservation_area_id'] ?? null,
            'priority' => $data['priority'],
        ]);
        $remark = $data['remark'] ?? null;
        if (! $grievance->isDirty() && blank($remark)) {
            return false;
        }

        $officerChanged = $grievance->isDirty('assigned_to');
        DB::transaction(function () use ($grievance, $by, $before, $officer, $remark, $officerChanged) {
            if ($grievance->isDirty(['assigned_to', 'assigned_department'])) {
                $grievance->assigned_by = $by->id;
                $grievance->assigned_at = now();
            }
            $changes = collect($grievance->getDirty())->only(array_keys($before))
                ->map(fn ($v, $k) => ['from' => $before[$k], 'to' => $v])->all();
            $grievance->save();

            $name = fn ($id) => $id ? (User::find($id)?->name ?? "user #{$id}") : 'nobody';
            $area = fn ($id) => $id ? (ConservationArea::find($id)?->short_name ?? "area #{$id}") : 'Not area-specific';
            if (isset($changes['assigned_to']) || isset($changes['assigned_department'])) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::ASSIGNMENT,
                    'from_value' => $name($before['assigned_to']), 'to_value' => $officer?->name ?? 'nobody',
                    'body' => $grievance->assigned_department ? "Department: {$grievance->assigned_department}" : null,
                ]);
            }
            if (isset($changes['conservation_area_id'])) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::AREA,
                    'from_value' => $area($before['conservation_area_id']), 'to_value' => $area($grievance->conservation_area_id),
                ]);
            }
            if (isset($changes['priority'])) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::PRIORITY,
                    'from_value' => $before['priority'], 'to_value' => $grievance->priority,
                ]);
            }
            if (filled($remark)) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::REMARK,
                    'kind' => 'note', 'body' => $remark,
                ]);
            }

            if ($changes) {
                ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_ASSIGNED, $grievance,
                    "Complaint {$grievance->reference}: ".($officerChanged ? 'assigned to '.($officer?->name ?? 'nobody') : 'assignment details updated').'.',
                    $changes);
            }
        });

        if ($officerChanged && $officer) {
            $this->mailer->assigned($grievance, $officer);
        }

        return true;
    }

    public function remark(Grievance $grievance, User $by, string $kind, string $body): void
    {
        GrievanceUpdate::create([
            'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::REMARK,
            'kind' => $kind, 'body' => $body,
        ]);
        ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_UPDATED, $grievance,
            "Complaint {$grievance->reference}: internal remark added (".(Grievance::REMARK_KINDS[$kind] ?? $kind).').');
    }

    /** Record the resolution, mark the complaint Resolved and send the final response. */
    public function resolve(Grievance $grievance, User $by, array $data): void
    {
        $from = $grievance->status;

        DB::transaction(function () use ($grievance, $by, $data, $from) {
            $grievance->fill([
                'resolution_summary' => $data['resolution_summary'],
                'action_taken' => $data['action_taken'],
                'final_response' => $data['final_response'],
                'resolved_by' => $by->id,
                'resolved_at' => now(),
                'status' => Grievance::RESOLVED,
                'closed_at' => null,
            ])->save();

            GrievanceUpdate::create([
                'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::RESOLUTION,
                'body' => "Resolution summary: {$data['resolution_summary']}\n\nAction taken: {$data['action_taken']}",
            ]);
            GrievanceUpdate::create([
                'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::RESPONSE,
                'body' => $data['final_response'], 'internal' => false,
            ]);
            if ($from !== Grievance::RESOLVED) {
                GrievanceUpdate::create([
                    'grievance_id' => $grievance->id, 'user_id' => $by->id, 'type' => GrievanceUpdate::STATUS,
                    'from_value' => $from, 'to_value' => Grievance::RESOLVED,
                ]);
            }
            ActivityLog::record(ActivityLog::ACTION_GRIEVANCE_RESOLVED, $grievance,
                "Complaint {$grievance->reference} resolved.",
                ['status' => ['from' => $from, 'to' => Grievance::RESOLVED]]);
        });

        $this->mailer->resolved($grievance);
    }

    // ---- attachments -------------------------------------------------------

    public function attachmentPath(GrievanceAttachment $attachment): ?string
    {
        $file = self::DIR.'/'.$attachment->grievance->reference.'/'.basename($attachment->stored_name);

        return Storage::disk(self::DISK)->exists($file) ? Storage::disk(self::DISK)->path($file) : null;
    }

    /** @return string the stored path, relative to the disk */
    private function storeAttachment(Grievance $grievance, UploadedFile $file): string
    {
        $mime = ReceiptStore::detectType($file);
        if (! $mime) {
            throw ValidationException::withMessages(['attachments' => 'Please attach JPG, PNG or PDF files only.']);
        }

        $name = Str::uuid().'.'.ReceiptStore::TYPES[$mime];
        $dir = self::DIR.'/'.$grievance->reference;
        if (! Storage::disk(self::DISK)->putFileAs($dir, $file, $name)) {
            throw ValidationException::withMessages(['attachments' => 'A file could not be saved. Please try again.']);
        }

        GrievanceAttachment::create([
            'grievance_id' => $grievance->id,
            'original_name' => self::safeName($file->getClientOriginalName(), ReceiptStore::TYPES[$mime]),
            'stored_name' => $name,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
        ]);

        return "{$dir}/{$name}";
    }

    /** The visitor's file name, cut down to letters, digits and a few signs, with the real extension. */
    public static function safeName(string $name, string $ext): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', $base) ?? '', ' ._') ?: 'attachment';

        return mb_substr($base, 0, 120).'.'.$ext;
    }

    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                Storage::disk(self::DISK)->delete($path);
            } catch (\Throwable $e) {
                Log::warning("Complaint attachment {$path} could not be removed: ".$e->getMessage());
            }
        }
    }
}

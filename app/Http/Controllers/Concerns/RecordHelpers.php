<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ActivityLog;
use App\Support\ResponsiveImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Photo upload and audit helpers shared by the admin record screens. */
trait RecordHelpers
{
    /** Validation rules for the optional photo field. */
    protected function photoRules(): array
    {
        return [
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:20480', 'dimensions:min_width=640'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    protected function photoMessages(): array
    {
        return ['photo.dimensions' => 'Photos must be at least 640 pixels wide.', 'photo.max' => 'Photos must be 20 MB or smaller.'];
    }

    /** Store an uploaded photo in $field (replacing the old one), or remove it when asked. */
    protected function applyPhoto(Request $request, Model $model, string $directory, string $field = 'image'): void
    {
        if ($request->hasFile('photo')) {
            try {
                $image = ResponsiveImage::store($request->file('photo'), $directory);
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['photo' => 'That file could not be read as a photo.']);
            }
            ResponsiveImage::delete($model->getOriginal($field));
            $model->{$field} = $image['key'];
        } elseif ($request->boolean('remove_photo') && $model->{$field}) {
            ResponsiveImage::delete($model->{$field});
            $model->{$field} = null;
        }
    }

    /** Audit an update with only the fields that changed. */
    protected function auditUpdate(Model $model, array $before, string $description): void
    {
        $after = $model->only(array_keys($before));
        $norm = fn ($v) => is_array($v) ? json_encode($v) : (string) $v;
        $changed = array_keys(array_filter($after, fn ($v, $k) => $norm($v) !== $norm($before[$k] ?? null), ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $model, $description, changes: [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
            ]);
        }
    }
}

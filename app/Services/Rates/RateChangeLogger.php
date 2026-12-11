<?php

namespace App\Services\Rates;

use App\Models\RateChangeLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Saves rate records and writes one rate_change_log row per changed field
 * (old value, new value, user, time).
 */
class RateChangeLogger
{
    /** Fill and save $model; log every field whose value actually changed. Returns the number of fields changed. */
    public function update(?int $rateCardId, Model $model, array $attributes): int
    {
        $model->fill($attributes);
        $dirty = array_keys($model->getDirty());
        if ($dirty === []) {
            return 0;
        }

        $old = [];
        foreach ($dirty as $field) {
            $old[$field] = $model->getOriginal($field);
        }
        $model->save();

        foreach ($dirty as $field) {
            $this->log($rateCardId, $model->getTable(), $model->getKey(), $field, $old[$field], $model->getAttribute($field));
        }

        return count($dirty);
    }

    public function created(?int $rateCardId, Model $model, string $summary): void
    {
        $this->log($rateCardId, $model->getTable(), $model->getKey(), '(created)', null, $summary);
    }

    public function deleted(?int $rateCardId, Model $model, string $summary): void
    {
        $this->log($rateCardId, $model->getTable(), $model->getKey(), '(deleted)', $summary, null);
    }

    public function log(?int $rateCardId, string $table, int $recordId, string $field, $old, $new): void
    {
        RateChangeLog::create([
            'rate_card_id' => $rateCardId,
            'table_name' => $table,
            'record_id' => $recordId,
            'field_name' => $field,
            'old_value' => $this->text($old),
            'new_value' => $this->text($new),
            'changed_by' => auth()->id(),
            'changed_at' => now(),
        ]);
    }

    private function text($value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'yes' : 'no',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => mb_substr((string) $value, 0, 255),
        };
    }
}

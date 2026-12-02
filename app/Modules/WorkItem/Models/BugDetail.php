<?php

namespace App\Modules\WorkItem\Models;

use App\Modules\WorkItem\Enums\BugSeverity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bug-only fields of a `bug` work item (one-to-one).
 *
 * @property int $id
 * @property int $work_item_id
 * @property BugSeverity $severity
 * @property string|null $steps
 * @property string|null $expected
 * @property string|null $actual
 * @property string|null $affected_version
 * @property string|null $environment
 * @property string|null $resolution
 * @property CarbonImmutable|null $resolved_at
 */
#[Fillable(['severity', 'steps', 'expected', 'actual', 'affected_version', 'environment', 'resolution'])]
class BugDetail extends Model
{
    /** Request fields stored here rather than on the work item. */
    public const FIELDS = ['severity', 'steps', 'expected', 'actual', 'affected_version', 'environment', 'resolution'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['severity' => BugSeverity::class, 'resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'work_item_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'severity' => $this->severity->value,
            'steps' => $this->steps,
            'expected' => $this->expected,
            'actual' => $this->actual,
            'affectedVersion' => $this->affected_version,
            'environment' => $this->environment,
            'resolution' => $this->resolution,
            'resolvedAt' => $this->resolved_at?->toIso8601String(),
        ];
    }
}

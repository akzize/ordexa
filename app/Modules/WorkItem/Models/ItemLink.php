<?php

namespace App\Modules\WorkItem\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Directional link between two work items of one project (a bug's related tasks).
 * Written only through SaveWorkItem::link(), which sets every column explicitly.
 *
 * @property int $id
 * @property int $project_id
 * @property int $source_id
 * @property int $target_id
 * @property string $kind
 */
class ItemLink extends Model
{
    public const KIND_RELATES = 'relates';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'source_id');
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'target_id');
    }
}

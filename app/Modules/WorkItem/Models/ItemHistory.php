<?php

namespace App\Modules\WorkItem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One changed field of a work item. Values are snapshots (a status keeps its name
 * and category), so history still reads correctly after renames.
 *
 * @property int $id
 * @property int $work_item_id
 * @property int|null $actor_id
 * @property string $field
 * @property mixed $old_value
 * @property mixed $new_value
 * @property Carbon $occurred_at
 */
#[Table('item_history')]
#[WithoutTimestamps]
class ItemHistory extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['old_value' => 'json', 'new_value' => 'json', 'occurred_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

<?php

namespace App\Modules\WorkItem\Models;

use App\Models\User;
use App\Modules\Content\Models\Content;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Policies\WorkItemPolicy;
use Carbon\CarbonImmutable;
use Database\Factories\WorkItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A task or a bug (type). Subtasks nest through parent_id within one project.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $parent_id
 * @property int $status_id
 * @property int|null $creator_id
 * @property string $type
 * @property WorkItemCategory $category
 * @property string $title
 * @property WorkItemPriority $priority
 * @property string $position
 * @property CarbonImmutable|null $due_at
 * @property int|null $estimated_minutes
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['parent_id', 'status_id', 'category', 'title', 'priority', 'due_at', 'estimated_minutes'])]
#[UseFactory(WorkItemFactory::class)]
#[UsePolicy(WorkItemPolicy::class)]
class WorkItem extends Model
{
    /** @use HasFactory<WorkItemFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_TASK = 'task';

    /** A bug: a work item with a BugDetail row (M05). */
    public const TYPE_BUG = 'bug';

    public function isBug(): bool
    {
        return $this->type === self::TYPE_BUG;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => WorkItemCategory::class,
            'priority' => WorkItemPriority::class,
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'estimated_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Status, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * @return HasMany<ItemHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(ItemHistory::class);
    }

    /**
     * The description document (M06), created on its first save.
     *
     * @return BelongsTo<Content, $this>
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * @return HasOne<BugDetail, $this>
     */
    public function bug(): HasOne
    {
        return $this->hasOne(BugDetail::class);
    }

    /**
     * Outgoing links; also the scope for {link} route bindings under {item}.
     *
     * @return HasMany<ItemLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(ItemLink::class, 'source_id');
    }

    /**
     * @return HasMany<ItemLink, $this>
     */
    public function backlinks(): HasMany
    {
        return $this->hasMany(ItemLink::class, 'target_id');
    }
}

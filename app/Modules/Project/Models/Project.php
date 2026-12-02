<?php

namespace App\Modules\Project\Models;

use App\Modules\Content\Models\Content;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Policies\ProjectPolicy;
use App\Modules\WorkItem\Models\Status;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Models\Workspace;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property ProjectStatus $status
 * @property string $progress_mode
 * @property int|null $manual_progress
 * @property Carbon|null $start_date
 * @property Carbon|null $due_date
 * @property string|null $icon
 * @property string|null $color
 * @property Carbon|null $archived_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['parent_id', 'name', 'description', 'status', 'progress_mode', 'manual_progress', 'start_date', 'due_date', 'icon', 'color'])]
#[UseFactory(ProjectFactory::class)]
#[UsePolicy(ProjectPolicy::class)]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    public const PROGRESS_CALCULATED = 'calculated';

    public const PROGRESS_MANUAL = 'manual';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'manual_progress' => 'integer',
            'start_date' => 'date',
            'due_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @return list<string>
     */
    public function enabledModules(): array
    {
        $enabled = $this->modules->where('enabled', true)->pluck('module_key')->all();

        return array_values(array_filter(ProjectModule::values(), fn (string $key): bool => in_array($key, $enabled, true)));
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Status, $this>
     */
    public function statuses(): HasMany
    {
        return $this->hasMany(Status::class)->orderBy('position');
    }

    /**
     * Work items; also the scope for {item} route bindings under {project}.
     *
     * @return HasMany<WorkItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkItem::class);
    }

    public function hasModule(ProjectModule $module): bool
    {
        return in_array($module->value, $this->enabledModules(), true);
    }

    /**
     * The project notes document (M06), created on its first save.
     *
     * @return BelongsTo<Content, $this>
     */
    public function notes(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'notes_content_id');
    }

    /**
     * @return HasMany<ProjectModuleSetting, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(ProjectModuleSetting::class);
    }
}

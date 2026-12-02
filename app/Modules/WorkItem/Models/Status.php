<?php

namespace App\Modules\WorkItem\Models;

use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property StatusCategory $category
 * @property string $color
 * @property int $position
 */
#[Fillable(['name', 'category', 'color', 'position'])]
class Status extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => StatusCategory::class, 'position' => 'integer'];
    }

    /**
     * @return array{id: int, name: string, category: string, color: string}
     */
    public function summary(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'category' => $this->category->value, 'color' => $this->color];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}

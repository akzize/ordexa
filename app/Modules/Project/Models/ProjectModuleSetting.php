<?php

namespace App\Modules\Project\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_id
 * @property string $module_key
 * @property bool $enabled
 * @property array<string, mixed> $settings
 */
#[Table('project_modules')]
#[Fillable(['module_key', 'enabled', 'settings'])]
class ProjectModuleSetting extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['settings' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'settings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}

<?php

namespace App\Modules\Activity\Models;

use App\Models\User;
use App\Modules\Project\Models\Project;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * User-facing project activity feed (not the security audit log). `source` tells
 * manual entries from automatic ones (PRD §4).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $project_id
 * @property int|null $actor_id
 * @property string $kind
 * @property string $source
 * @property string $subject_kind
 * @property int|null $subject_id
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 */
#[WithoutTimestamps]
class Activity extends Model
{
    public const SOURCE_MANUAL = 'manual';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(string $kind, Project $project, ?User $actor, Model $subject, array $payload = []): self
    {
        return self::query()->create([
            'workspace_id' => $project->workspace_id,
            'project_id' => $project->id,
            'actor_id' => $actor?->getKey(),
            'kind' => $kind,
            'source' => self::SOURCE_MANUAL,
            'subject_kind' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only security trail (PRD §11). Write entries with AuditLog::record().
 *
 * @property int $id
 * @property int|null $workspace_id
 * @property int|null $actor_id
 * @property string $event
 * @property string|null $target_kind
 * @property int|null $target_id
 * @property array<string, mixed> $metadata
 * @property Carbon $occurred_at
 */
#[WithoutTimestamps]
class AuditLog extends Model
{
    /** Metadata keys never stored, whatever the caller passes. */
    private const SECRET_KEY_PATTERN = '/pass|secret|token|key|code|cookie|session/i';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are append-only.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $event,
        ?User $actor = null,
        ?Workspace $workspace = null,
        ?Model $target = null,
        array $metadata = [],
    ): self {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $metadata += [
                'ip' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 255),
            ];
        }

        return self::query()->create([
            'event' => $event,
            'actor_id' => $actor?->getKey(),
            'workspace_id' => $workspace?->getKey(),
            'target_kind' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'metadata' => self::withoutSecrets($metadata),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private static function withoutSecrets(array $metadata): array
    {
        return array_filter(
            $metadata,
            fn (string $key): bool => ! preg_match(self::SECRET_KEY_PATTERN, $key),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}

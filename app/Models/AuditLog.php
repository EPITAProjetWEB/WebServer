<?php

namespace App\Models;

use App\Enums\AuditAction;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An entry of the audit log: who did what, on what, and when.
 *
 * Entries are append-only. The user and the subject are snapshotted, so an
 * entry stays readable after they are deleted.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property string|null $user_email
 * @property AuditAction $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read Model|null $subject
 */
#[Fillable(['user_id', 'user_name', 'user_email', 'action', 'subject_type', 'subject_id', 'subject_label', 'properties', 'ip_address', 'user_agent'])]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * Keep the entries immutable once written.
     */
    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Audit log entries cannot be modified.'));
        static::deleting(fn (): never => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'properties' => 'array',
        ];
    }

    /**
     * Get the user who performed the action, when they still exist.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the model the action was performed on, when it still exists.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Determine whether the entry was written by a user who has since been deleted.
     */
    public function hasDeletedUser(): bool
    {
        return $this->user_id === null && $this->user_email !== null;
    }

    /**
     * Narrow the query with the filters of the log viewer. Empty filters are ignored.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function filter(
        Builder $query,
        ?AuditAction $action = null,
        string $user = '',
        string $subject = '',
        ?string $from = null,
        ?string $until = null,
    ): void {
        $query
            ->when($action !== null, fn (Builder $query) => $query->where('action', $action))
            ->when($user !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('user_name', 'like', '%'.$user.'%')
                ->orWhere('user_email', 'like', '%'.$user.'%')))
            ->when($subject !== '', fn (Builder $query) => $query->where('subject_label', 'like', '%'.$subject.'%'))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($until !== null, fn (Builder $query) => $query->where('created_at', '<=', Carbon::parse($until)->endOfDay()));
    }
}

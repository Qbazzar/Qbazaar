<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\ReportTarget;
use App\Enums\StaffRole;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * User-submitted abuse report.
 *
 * The polymorphic target is materialised by `target_type` + `target_id`
 * rather than Laravel's `morphTo` because the target column doesn't follow
 * the standard `…able_type` FQCN convention (we store short slugs like
 * "ad"/"user" for OpenAPI friendliness). Resolution to a concrete model
 * lives in {@see App\Services\Reports\ReportTargetResolver}.
 *
 * A null reporter marks a report raised by auto-moderation.
 *
 * @property string $id
 * @property string $reference
 * @property string|null $reporter_id
 * @property ReportTarget $target_type
 * @property string $target_id
 * @property ReportCategory $category
 * @property string|null $description
 * @property ReportStatus $status
 * @property string|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $admin_notes
 * @property string|null $assigned_to
 * @property string|null $escalated_to_role
 * @property Carbon|null $escalated_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property User|null $reporter
 * @property User|null $reviewer
 * @property User|null $assignee
 */
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory, HasUlids;

    protected $table = 'reports';

    /** @var string */
    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'reporter_id',
        'target_type',
        'target_id',
        'category',
        'description',
        'status',
        'reviewed_by',
        'reviewed_at',
        'admin_notes',
        'assigned_to',
        'escalated_to_role',
        'escalated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_type' => ReportTarget::class,
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
            'reviewed_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The reference is the tail of the id, so it is set together with it.
        static::creating(function (Report $report): void {
            $report->id ??= $report->newUniqueId();
            $report->reference = ($report->getAttributes()['reference'] ?? null) ?? self::referenceFor($report->id);
        });

        // Reports written by the previous release during the deploy have no reference yet.
        static::saving(function (Report $report): void {
            if ($report->exists && ($report->getAttributes()['reference'] ?? null) === null) {
                $report->reference = self::referenceFor($report->id);
            }
        });
    }

    /** @return Attribute<string, string|null> */
    protected function reference(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? self::referenceFor((string) $this->id),
            set: fn (?string $value): ?string => $value,
        );
    }

    /** Whether the staff member's rank reaches the queue the report was escalated to. */
    public function isDecidableBy(User $staff): bool
    {
        $queue = $this->escalated_to_role === null ? null : StaffRole::tryFrom($this->escalated_to_role);

        return $queue === null || StaffRole::rankOf($staff) >= $queue->rank();
    }

    /** The short code a reporter quotes to support, such as R-7K2M9Q4X. */
    public static function referenceFor(string $id): string
    {
        return 'R-' . strtoupper(substr($id, -8));
    }

    /* ──────────────────────────────────────────────────────────────────
     *  Relations
     * ──────────────────────────────────────────────────────────────────*/

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<ReportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /* ──────────────────────────────────────────────────────────────────
     *  Scopes
     * ──────────────────────────────────────────────────────────────────*/

    /**
     * Reports filed by `$reporterId` within the last `$days` days against
     * the given target. Powers the duplicate-report guard.
     *
     * @param Builder<Report> $query
     * @return Builder<Report>
     */
    public function scopeRecentDuplicate(
        Builder $query,
        string $reporterId,
        ReportTarget $targetType,
        string $targetId,
        int $days,
    ): Builder {
        return $query
            ->where('reporter_id', $reporterId)
            ->where('target_type', $targetType->value)
            ->where('target_id', $targetId)
            ->where('created_at', '>=', now()->subDays($days));
    }
}

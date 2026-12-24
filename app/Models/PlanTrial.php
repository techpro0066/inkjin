<?php

namespace App\Models;

use App\Support\FoundingPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One free trial an account started. The account's current plan lives in user_details.plan_id.
 *
 * previous_plan_id: plan before the trial (0 = Founding, NULL = none).
 */
class PlanTrial extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'plan_id',
        'previous_plan_id',
        'trial_days',
        'started_at',
        'ends_at',
        'status',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'plan_id' => 'integer',
            'previous_plan_id' => 'integer',
            'trial_days' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->active()->where('ends_at', '<=', now());
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE && $this->ends_at?->isFuture();
    }

    public function daysLeft(): int
    {
        if (! $this->ends_at || $this->ends_at->isPast()) {
            return 0;
        }

        return (int) ceil(now()->diffInMinutes($this->ends_at) / 1440);
    }

    /**
     * Trial time left when the artist switched away early (status cancelled). They get it back if
     * they choose the plan again. Expired trials (and converted ones) have nothing left.
     */
    public function unusedSeconds(): int
    {
        if ($this->status !== self::STATUS_CANCELLED || ! $this->ends_at || ! $this->ended_at) {
            return 0;
        }

        return max(0, (int) $this->ended_at->diffInSeconds($this->ends_at, false));
    }

    public function unusedDays(): int
    {
        return (int) ceil($this->unusedSeconds() / 86400);
    }

    public function previousWasFounding(): bool
    {
        return FoundingPlan::isFoundingPlanId($this->previous_plan_id);
    }
}

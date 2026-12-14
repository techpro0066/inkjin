<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtistPayout extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'booking_id',
        'amount',
        'artist_amount',
        'studio_amount',
        'stripe_transfer_id',
        'stripe_account_id',
        'studio_stripe_transfer_id',
        'studio_stripe_account_id',
        'currency',
        'status',
        'failure_reason',
        'funds_status_at_attempt',
        'funds_blocked_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'artist_amount' => 'decimal:2',
        'studio_amount' => 'decimal:2',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}

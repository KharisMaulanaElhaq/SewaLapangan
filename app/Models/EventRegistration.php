<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventRegistration extends Model
{
    use HasFactory;

    public const STATUS_PENDING_PAYMENT = 'PENDING_PAYMENT';

    public const STATUS_CONFIRMED = 'CONFIRMED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_EXPIRED = 'EXPIRED';

    public const STATUS_DISQUALIFIED = 'DISQUALIFIED';

    public const REFUND_NONE = 'NONE';

    public const REFUND_PENDING = 'PENDING_REFUND';

    public const REFUND_COMPLETED = 'REFUNDED';

    protected $fillable = [
        'registration_code',
        'event_id',
        'user_id',
        'participant_name',
        'contact_phone',
        'team_logo_url',
        'group_name',
        'notes',
        'fee_amount',
        'cancel_free_hours_snapshot',
        'cancel_refund_percent_snapshot',
        'status',
        'expires_at',
        'cancelled_at',
        'cancellation_reason',
        'refund_amount',
        'refund_status',
        'refunded_at',
        'refund_reference',
        'registered_at',
    ];

    protected function casts(): array
    {
        return [
            'fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'cancel_free_hours_snapshot' => 'integer',
            'cancel_refund_percent_snapshot' => 'integer',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
            'registered_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(EventRegistrationMember::class, 'registration_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EventPayment::class, 'registration_id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(EventPayment::class, 'registration_id')->latestOfMany();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SparringPost extends Model
{
    use HasFactory;

    public const TYPE_SPARRING_TEAM = 'sparring_team';

    public const TYPE_OPEN_PLAY = 'open_play';

    public const SKILL_BEGINNER = 'beginner';

    public const SKILL_INTERMEDIATE = 'intermediate';

    public const SKILL_ADVANCED = 'advanced';

    public const SKILL_ALL = 'all';

    public const STATUS_OPEN = 'OPEN';

    public const STATUS_FULL = 'FULL';

    public const STATUS_CLOSED = 'CLOSED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const ALLOWED_MATCH_TYPES = [
        self::TYPE_SPARRING_TEAM,
        self::TYPE_OPEN_PLAY,
    ];

    public const ALLOWED_SKILL_LEVELS = [
        self::SKILL_BEGINNER,
        self::SKILL_INTERMEDIATE,
        self::SKILL_ADVANCED,
        self::SKILL_ALL,
    ];

    public const ALLOWED_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_FULL,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'booking_id',
        'host_user_id',
        'title',
        'match_type',
        'skill_level',
        'needed_slots',
        'filled_slots',
        'cost_per_slot',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'needed_slots' => 'integer',
            'filled_slots' => 'integer',
            'cost_per_slot' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(SparringParticipant::class, 'sparring_post_id');
    }

    public function acceptedParticipants(): HasMany
    {
        return $this->hasMany(SparringParticipant::class, 'sparring_post_id')
            ->where('status', SparringParticipant::STATUS_ACCEPTED);
    }

    public function pendingParticipants(): HasMany
    {
        return $this->hasMany(SparringParticipant::class, 'sparring_post_id')
            ->where('status', SparringParticipant::STATUS_PENDING);
    }

    public function remainingSlots(): int
    {
        return max(0, (int) $this->needed_slots - (int) $this->filled_slots);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isFull(): bool
    {
        return $this->status === self::STATUS_FULL;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function getMatchTypeLabelAttribute(): string
    {
        return match ($this->match_type) {
            self::TYPE_SPARRING_TEAM => 'Sparring Tim',
            self::TYPE_OPEN_PLAY => 'Open Play (Main Bareng)',
            default => $this->match_type,
        };
    }

    public function getSkillLevelLabelAttribute(): string
    {
        return match ($this->skill_level) {
            self::SKILL_BEGINNER => 'Beginner',
            self::SKILL_INTERMEDIATE => 'Intermediate',
            self::SKILL_ADVANCED => 'Advanced',
            self::SKILL_ALL => 'Semua Level',
            default => ucfirst((string) $this->skill_level),
        };
    }
}

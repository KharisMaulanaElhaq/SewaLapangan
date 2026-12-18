<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_OPEN = 'OPEN';

    public const STATUS_REGISTRATION_CLOSED = 'REGISTRATION_CLOSED';

    public const STATUS_ONGOING = 'ONGOING';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const PUBLIC_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_REGISTRATION_CLOSED,
        self::STATUS_ONGOING,
        self::STATUS_COMPLETED,
    ];

    public const ACTIVE_BLOCKING_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_REGISTRATION_CLOSED,
        self::STATUS_ONGOING,
    ];

    public const PARTICIPANT_INDIVIDUAL = 'individual';

    public const PARTICIPANT_TEAM = 'team';

    public const FORMAT_KNOCKOUT = 'knockout';

    public const FORMAT_ROUND_ROBIN = 'round_robin';

    public const FORMAT_GROUP_KNOCKOUT = 'group_knockout';

    public const FORMAT_SINGLE_MATCH = 'single_match';

    protected $fillable = [
        'venue_id',
        'created_by',
        'title',
        'slug',
        'sport_type',
        'event_type',
        'competition_format',
        'participant_type',
        'min_team_members',
        'max_team_members',
        'description',
        'rules',
        'prize_info',
        'banner_url',
        'is_free',
        'registration_fee',
        'is_refundable',
        'cancel_free_hours',
        'cancel_refund_percent',
        'max_participants',
        'registration_open_at',
        'registration_close_at',
        'start_at',
        'end_at',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_free' => 'boolean',
            'is_refundable' => 'boolean',
            'registration_fee' => 'decimal:2',
            'min_team_members' => 'integer',
            'max_team_members' => 'integer',
            'cancel_free_hours' => 'integer',
            'cancel_refund_percent' => 'integer',
            'max_participants' => 'integer',
            'registration_open_at' => 'datetime',
            'registration_close_at' => 'datetime',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function courtSchedules(): HasMany
    {
        return $this->hasMany(EventCourtSchedule::class, 'event_id')->orderBy('start_at');
    }

    public function scheduleBlocks(): HasMany
    {
        return $this->hasMany(ScheduleBlock::class, 'event_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'event_id');
    }

    public function confirmedRegistrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'event_id')
            ->where('status', EventRegistration::STATUS_CONFIRMED);
    }

    public function activeRegistrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'event_id')
            ->where(function ($q) {
                $q->where('status', EventRegistration::STATUS_CONFIRMED)
                    ->orWhere(function ($sub) {
                        $sub->where('status', EventRegistration::STATUS_PENDING_PAYMENT)
                            ->where('expires_at', '>', now());
                    });
            });
    }

    public function matches(): HasMany
    {
        return $this->hasMany(EventMatch::class, 'event_id')
            ->orderBy('round_order')
            ->orderBy('match_number');
    }

    public function isTeamEvent(): bool
    {
        return $this->participant_type === self::PARTICIPANT_TEAM;
    }

    public function isPublic(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draf',
            self::STATUS_PENDING_REVIEW => 'Menunggu Persetujuan Admin',
            self::STATUS_REJECTED => 'Ditolak Admin',
            self::STATUS_OPEN => 'Pendaftaran Dibuka',
            self::STATUS_REGISTRATION_CLOSED => 'Pendaftaran Ditutup',
            self::STATUS_ONGOING => 'Sedang Berjalan',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => $this->status,
        };
    }

    public function getFormatLabelAttribute(): string
    {
        return match ($this->competition_format) {
            self::FORMAT_KNOCKOUT => 'Sistem Gugur (Knockout)',
            self::FORMAT_ROUND_ROBIN => 'Liga / Round Robin',
            self::FORMAT_GROUP_KNOCKOUT => 'Fase Grup + Sistem Gugur',
            self::FORMAT_SINGLE_MATCH => 'Pertandingan Tunggal / Fun Match',
            default => ucfirst(str_replace('_', ' ', $this->competition_format)),
        };
    }
}

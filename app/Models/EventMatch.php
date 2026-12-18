<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventMatch extends Model
{
    use HasFactory;

    public const STATUS_SCHEDULED = 'SCHEDULED';

    public const STATUS_LIVE = 'LIVE';

    public const STATUS_FINISHED = 'FINISHED';

    public const STATUS_WALKOVER = 'WALKOVER';

    public const STATUS_POSTPONED = 'POSTPONED';

    protected $fillable = [
        'event_id',
        'court_id',
        'round_name',
        'round_order',
        'match_number',
        'participant_a_id',
        'participant_b_id',
        'scheduled_at',
        'score_a',
        'score_b',
        'score_detail',
        'winner_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'round_order' => 'integer',
            'match_number' => 'integer',
            'score_a' => 'integer',
            'score_b' => 'integer',
            'scheduled_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class, 'court_id');
    }

    public function participantA(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'participant_a_id');
    }

    public function participantB(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'participant_b_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'winner_id');
    }
}

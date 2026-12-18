<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventRegistrationMember extends Model
{
    use HasFactory;

    protected $fillable = [
        'registration_id',
        'member_name',
        'member_phone',
        'jersey_number',
        'role_in_team',
    ];

    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'registration_id');
    }
}

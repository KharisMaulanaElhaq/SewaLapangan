<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    use HasFactory;

    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'venue_id',
        'code',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'max_discount_amount',
        'quota',
        'used_count',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'quota' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Normalize voucher codes to uppercase without surrounding whitespace.
     */
    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'voucher_id');
    }

    public function isGlobal(): bool
    {
        return $this->venue_id === null;
    }

    public function remainingQuota(): int
    {
        return max(0, $this->quota - $this->used_count);
    }

    public function isExhausted(): bool
    {
        return $this->used_count >= $this->quota;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && Carbon::now()->gte($this->expires_at);
    }

    public function hasNotStarted(): bool
    {
        return $this->starts_at !== null && Carbon::now()->lt($this->starts_at);
    }

    /**
     * Discount for a given order amount:
     * - percentage: min(total * value / 100, max_discount_amount)
     * - fixed: min(value, total)
     */
    public function calculateDiscount(float $totalPrice): float
    {
        if ($this->discount_type === self::TYPE_PERCENTAGE) {
            $discount = $totalPrice * (float) $this->discount_value / 100;
            if ($this->max_discount_amount !== null) {
                $discount = min($discount, (float) $this->max_discount_amount);
            }
        } else {
            $discount = (float) $this->discount_value;
        }

        return round(max(0, min($discount, $totalPrice)), 2);
    }
}

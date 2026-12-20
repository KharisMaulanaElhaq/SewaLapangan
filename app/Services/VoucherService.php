<?php

namespace App\Services;

use App\Exceptions\VoucherException;
use App\Models\Booking;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;

class VoucherService
{
    /**
     * Find a voucher by its code (case-insensitive). Optionally lock the row for update.
     *
     * @throws VoucherException
     */
    public function findByCode(string $code, bool $lockForUpdate = false): Voucher
    {
        $query = Voucher::where('code', Voucher::normalizeCode($code));

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $voucher = $query->first();

        if (! $voucher) {
            throw VoucherException::notFound();
        }

        return $voucher;
    }

    /**
     * Validate every business rule of a voucher against an order.
     *
     * @throws VoucherException
     */
    public function assertApplicable(Voucher $voucher, ?int $venueId, float $totalPrice): void
    {
        if (! $voucher->is_active) {
            throw VoucherException::inactive();
        }

        if ($voucher->hasNotStarted()) {
            throw VoucherException::notStarted();
        }

        if ($voucher->isExpired()) {
            throw VoucherException::expired();
        }

        if ($voucher->isExhausted()) {
            throw VoucherException::exhausted();
        }

        if ($voucher->venue_id !== null && $venueId !== null && (int) $voucher->venue_id !== (int) $venueId) {
            throw VoucherException::venueMismatch();
        }

        if ($totalPrice < (float) $voucher->min_order_amount) {
            throw VoucherException::minOrder((float) $voucher->min_order_amount);
        }
    }

    /**
     * Simulate a voucher discount before checkout (no quota is consumed).
     *
     * @return array{voucher: Voucher, total_price: float, discount_amount: float, net_total: float, dp_amount: float|null}
     *
     * @throws VoucherException
     */
    public function preview(string $code, ?int $venueId, float $totalPrice, ?int $dpPercent = null): array
    {
        $voucher = $this->findByCode($code);
        $this->assertApplicable($voucher, $venueId, $totalPrice);

        $discount = $voucher->calculateDiscount($totalPrice);
        $netTotal = round($totalPrice - $discount, 2);

        return [
            'voucher' => $voucher,
            'total_price' => round($totalPrice, 2),
            'discount_amount' => $discount,
            'net_total' => $netTotal,
            'dp_amount' => $dpPercent !== null ? self::calculateDp($netTotal, $dpPercent) : null,
        ];
    }

    /**
     * Atomically redeem one voucher quota. MUST be called inside DB::transaction:
     * the voucher row is locked (lockForUpdate) before checking used_count < quota,
     * preventing over-redemption under concurrent checkouts.
     *
     * @return array{voucher: Voucher, discount_amount: float}
     *
     * @throws VoucherException
     */
    public function redeem(string $code, int $venueId, float $totalPrice): array
    {
        $voucher = $this->findByCode($code, lockForUpdate: true);
        $this->assertApplicable($voucher, $venueId, $totalPrice);

        $discount = $voucher->calculateDiscount($totalPrice);
        $voucher->increment('used_count');

        return [
            'voucher' => $voucher->refresh(),
            'discount_amount' => $discount,
        ];
    }

    /**
     * Return the voucher quota of a booking that never got paid (EXPIRED / cancelled before payment).
     */
    public function release(Booking $booking): void
    {
        if (! $booking->voucher_id) {
            return;
        }

        DB::transaction(function () use ($booking) {
            $voucher = Voucher::where('id', $booking->voucher_id)->lockForUpdate()->first();

            if ($voucher && $voucher->used_count > 0) {
                $voucher->decrement('used_count');
            }
        });
    }

    /**
     * DP amount = round(net_total * dp_percent / 100), dp_percent clamped to 10..100.
     */
    public static function calculateDp(float $netTotal, int $dpPercent): float
    {
        $dpPercent = max(10, min(100, $dpPercent));

        return round(($netTotal * $dpPercent) / 100, 2);
    }
}

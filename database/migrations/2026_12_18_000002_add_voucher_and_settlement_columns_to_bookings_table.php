<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur 2 (KHA) - Kolom additive pada bookings untuk voucher & pelunasan sisa DP.
 * 100% backward-compatible: seluruh kolom nullable / memiliki default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('voucher_id')->nullable()->after('court_id')->constrained('vouchers')->nullOnDelete();
            $table->decimal('discount_amount', 12, 2)->default(0)->after('total_price');
            $table->decimal('paid_amount', 12, 2)->default(0)->after('dp_amount');
            $table->string('payment_status')->default('UNPAID')->after('paid_amount'); // UNPAID | DP_PAID | FULLY_PAID
        });

        // Backfill: booking lama yang sudah membayar DP (payment settlement) direkonsiliasi
        // agar paid_amount & payment_status mencerminkan kondisi sebenarnya.
        $settledTotals = DB::table('payments')
            ->select('booking_id', DB::raw('SUM(amount) as paid_total'))
            ->where('status', 'settlement')
            ->groupBy('booking_id')
            ->get();

        foreach ($settledTotals as $row) {
            $booking = DB::table('bookings')->where('id', $row->booking_id)->first();
            if (! $booking) {
                continue;
            }

            $paid = (float) $row->paid_total;
            $status = $paid >= (float) $booking->total_price ? 'FULLY_PAID' : ($paid > 0 ? 'DP_PAID' : 'UNPAID');

            DB::table('bookings')->where('id', $booking->id)->update([
                'paid_amount' => $paid,
                'payment_status' => $status,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['discount_amount', 'paid_amount', 'payment_status']);
        });
    }
};

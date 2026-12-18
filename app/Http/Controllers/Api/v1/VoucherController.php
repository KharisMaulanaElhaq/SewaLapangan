<?php

namespace App\Http\Controllers\Api\v1;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Models\Court;
use App\Services\BookingService;
use App\Services\VoucherService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VoucherController extends Controller
{
    public function __construct(
        protected VoucherService $voucherService,
        protected BookingService $bookingService
    ) {}

    /**
     * Check a promo code and simulate the discount before checkout (POST /api/v1/vouchers/validate).
     * Order total is computed from court_id + slots, or taken from total_price when no slots are given.
     */
    public function validateCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:50'],
            'court_id' => ['nullable', 'integer', 'exists:courts,id', 'required_with:slots'],
            'slots' => ['nullable', 'array', 'min:1'],
            'slots.*' => ['required', 'date'],
            'total_price' => ['nullable', 'numeric', 'min:0', 'required_without:slots'],
        ], [
            'code.required' => 'Kode voucher wajib diisi.',
            'total_price.required_without' => 'Sertakan slots (beserta court_id) atau total_price untuk simulasi potongan.',
            'court_id.required_with' => 'court_id wajib diisi bila slots dikirim.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data validasi voucher tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $court = $request->filled('court_id')
            ? Court::with(['venue', 'courtPrices'])->find($request->integer('court_id'))
            : null;

        $totalPrice = (float) $request->input('total_price', 0);
        if ($court && is_array($request->input('slots'))) {
            $totalPrice = 0;
            foreach ($request->input('slots') as $slotStart) {
                $startLocal = Carbon::parse($slotStart)->setTimezone('Asia/Jakarta');
                $totalPrice += $this->bookingService->calculateSlotPrice($court, $startLocal, $startLocal->isWeekend());
            }
        }

        try {
            $result = $this->voucherService->preview(
                code: $request->input('code'),
                venueId: $court?->venue_id,
                totalPrice: $totalPrice,
                dpPercent: $court ? (int) $court->venue->dp_percent : null
            );
        } catch (VoucherException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->httpStatus);
        }

        $voucher = $result['voucher'];

        return response()->json([
            'status' => 'success',
            'message' => 'Voucher valid dan dapat digunakan.',
            'data' => [
                'code' => $voucher->code,
                'discount_type' => $voucher->discount_type,
                'discount_value' => (float) $voucher->discount_value,
                'max_discount_amount' => $voucher->max_discount_amount !== null ? (float) $voucher->max_discount_amount : null,
                'remaining_quota' => $voucher->remainingQuota(),
                'expires_at' => $voucher->expires_at?->toIso8601String(),
                'total_price' => $result['total_price'],
                'discount_amount' => $result['discount_amount'],
                'net_total' => $result['net_total'],
                'dp_amount' => $result['dp_amount'],
            ],
        ]);
    }
}

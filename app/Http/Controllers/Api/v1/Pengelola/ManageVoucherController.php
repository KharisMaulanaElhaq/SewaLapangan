<?php

namespace App\Http\Controllers\Api\v1\Pengelola;

use App\Http\Controllers\Controller;
use App\Http\Resources\VoucherResource;
use App\Models\User;
use App\Models\Venue;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ManageVoucherController extends Controller
{
    /**
     * List vouchers (GET /api/v1/manage/vouchers).
     * Pengelola sees vouchers of their own venues; admin sees every voucher (including global ones).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Voucher::with('venue')->orderByDesc('created_at');

        if (! $user->isAdmin()) {
            $query->whereHas('venue', fn ($q) => $q->where('owner_id', $user->id));
        }

        if ($request->filled('venue_id')) {
            $query->where('venue_id', (int) $request->venue_id);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return response()->json([
            'status' => 'success',
            'data' => VoucherResource::collection($query->get()),
        ]);
    }

    /**
     * Create a promo voucher (POST /api/v1/manage/vouchers).
     * Pengelola must target one of their venues; only admin may create global vouchers (venue_id = null).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->filled('code')) {
            $request->merge(['code' => Voucher::normalizeCode((string) $request->input('code'))]);
        }

        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $validator->validated();
        $venueId = $data['venue_id'] ?? null;

        if ($venueId === null && ! $user->isAdmin()) {
            return $this->validationError(['venue_id' => ['Pengelola wajib memilih venue untuk voucher. Voucher global hanya dapat dibuat oleh admin.']]);
        }

        if ($venueId !== null && ! $this->ownsVenue($user, (int) $venueId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki wewenang untuk membuat voucher pada venue ini.',
                'code' => 'FORBIDDEN_ACCESS',
            ], 403);
        }

        $voucher = Voucher::create([
            'venue_id' => $venueId,
            'code' => $data['code'],
            'discount_type' => $data['discount_type'],
            'discount_value' => $data['discount_value'],
            'min_order_amount' => $data['min_order_amount'] ?? 0,
            'max_discount_amount' => $data['max_discount_amount'] ?? null,
            'quota' => $data['quota'],
            'used_count' => 0,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Voucher promo berhasil dibuat.',
            'data' => new VoucherResource($voucher->load('venue')),
        ], 201)->header('Location', '/api/v1/manage/vouchers/'.$voucher->id);
    }

    /**
     * Activate / deactivate or adjust a voucher (PATCH /api/v1/manage/vouchers/{id}).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $voucher = Voucher::with('venue')->find($id);

        if (! $voucher) {
            return $this->notFound();
        }

        if (! $this->canManage($user, $voucher)) {
            return $this->forbidden();
        }

        $validator = Validator::make($request->all(), [
            'is_active' => ['sometimes', 'boolean'],
            'quota' => ['sometimes', 'integer', 'min:'.max(1, $voucher->used_count)],
            'discount_value' => ['sometimes', 'numeric', 'gt:0', ($request->input('discount_type', $voucher->discount_type) === Voucher::TYPE_PERCENTAGE ? 'max:100' : 'max:999999999')],
            'discount_type' => ['sometimes', Rule::in([Voucher::TYPE_PERCENTAGE, Voucher::TYPE_FIXED])],
            'min_order_amount' => ['sometimes', 'numeric', 'min:0'],
            'max_discount_amount' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ], [
            'quota.min' => 'Kuota tidak boleh lebih kecil dari jumlah voucher yang sudah terpakai.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $voucher->update($validator->validated());

        return response()->json([
            'status' => 'success',
            'message' => $voucher->is_active ? 'Voucher berhasil diperbarui dan aktif.' : 'Voucher berhasil diperbarui dan dinonaktifkan.',
            'data' => new VoucherResource($voucher->fresh('venue')),
        ]);
    }

    /**
     * Delete a voucher that has never been used (DELETE /api/v1/manage/vouchers/{id}).
     */
    public function destroy(Request $request, int $id): JsonResponse|Response
    {
        $user = $request->user();
        $voucher = Voucher::with('venue')->find($id);

        if (! $voucher) {
            return $this->notFound();
        }

        if (! $this->canManage($user, $voucher)) {
            return $this->forbidden();
        }

        if ($voucher->used_count > 0 || $voucher->bookings()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Voucher sudah pernah digunakan dan tidak dapat dihapus. Nonaktifkan voucher sebagai gantinya.',
                'code' => 'VOUCHER_IN_USE',
            ], 409);
        }

        $voucher->delete();

        return response()->noContent();
    }

    protected function rules(): array
    {
        return [
            'venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'code' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Z0-9_-]+$/', 'unique:vouchers,code'],
            'discount_type' => ['required', Rule::in([Voucher::TYPE_PERCENTAGE, Voucher::TYPE_FIXED])],
            'discount_value' => ['required', 'numeric', 'gt:0', 'max:999999999', Rule::when(request('discount_type') === Voucher::TYPE_PERCENTAGE, ['max:100'])],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'gt:0'],
            'quota' => ['required', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:now', Rule::when(request()->filled('starts_at'), ['after:starts_at'])],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.unique' => 'Kode voucher sudah digunakan.',
            'code.regex' => 'Kode voucher hanya boleh berisi huruf, angka, tanda hubung (-) dan garis bawah (_).',
            'discount_type.in' => 'Tipe diskon harus percentage atau fixed.',
            'discount_value.max' => 'Nilai diskon persentase maksimal 100.',
            'quota.required' => 'Kuota voucher wajib diisi.',
            'expires_at.after' => 'Tanggal kedaluwarsa harus setelah sekarang dan setelah tanggal mulai.',
        ];
    }

    protected function ownsVenue(User $user, int $venueId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return Venue::where('id', $venueId)->where('owner_id', $user->id)->exists();
    }

    protected function canManage(User $user, Voucher $voucher): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $voucher->venue !== null && $voucher->venue->owner_id === $user->id;
    }

    protected function validationError($errors): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Data voucher yang dikirim tidak valid.',
            'errors' => $errors,
        ], 422);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Voucher tidak ditemukan.',
            'code' => 'RESOURCE_NOT_FOUND',
        ], 404);
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Anda tidak memiliki wewenang untuk mengelola voucher ini.',
            'code' => 'FORBIDDEN_ACCESS',
        ], 403);
    }
}

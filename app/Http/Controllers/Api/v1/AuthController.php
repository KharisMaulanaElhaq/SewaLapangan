<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Register a new user (penyewa or pengelola).
     * Pengelola starts in 'pending' status until verified by admin.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $role = $request->input('role', 'penyewa');
        $status = ($role === 'pengelola') ? 'pending' : 'active';

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'role' => $role,
            'status' => $status,
        ]);

        $token = null;
        if ($status === 'active') {
            $token = $user->createToken(
                $this->resolveDeviceName($request),
                ['*'],
                now()->addMinutes((int) config('sanctum.expiration', 10080))
            )->plainTextToken;
        }

        $message = ($status === 'pending')
            ? 'Pendaftaran akun pengelola berhasil! Akun Anda sedang menunggu verifikasi dari Admin sebelum dapat digunakan.'
            : 'Pendaftaran berhasil! Selamat datang di platform booking lapangan.';

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
                'is_pending_approval' => ($status === 'pending'),
            ],
        ], 201, ['Location' => '/api/v1/me']);
    }

    /**
     * Login user and issue Sanctum token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Kombinasi email dan kata sandi tidak cocok.'],
            ]);
        }

        if ($user->status === 'pending') {
            return response()->json([
                'status' => 'forbidden',
                'message' => 'Akun pengelola Anda masih dalam proses verifikasi oleh Admin. Silakan hubungi admin jika butuh bantuan.',
            ], 403);
        }

        if ($user->status === 'suspended') {
            return response()->json([
                'status' => 'forbidden',
                'message' => 'Akun Anda telah dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        $token = $user->createToken(
            $this->resolveDeviceName($request),
            ['*'],
            now()->addMinutes((int) config('sanctum.expiration', 10080))
        )->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil.',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
            ],
        ]);
    }

    /**
     * Get profile of authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => new UserResource($request->user()),
        ]);
    }

    /**
     * Update profile of authenticated user (name, phone, & password).
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        $data = [
            'name' => $request->validated('name'),
            'phone' => $request->validated('phone'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return response()->json([
            'status' => 'success',
            'message' => 'Profil berhasil diperbarui.',
            'data' => new UserResource($user->fresh()),
        ]);
    }

    /**
     * Logout and revoke tokens.
     */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /**
     * List all active Sanctum device sessions for the authenticated user.
     */
    public function sessions(Request $request): JsonResponse
    {
        $currentTokenId = $request->user()->currentAccessToken()?->id;

        $sessions = $request->user()->tokens()
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->get()
            ->map(function (PersonalAccessToken $token) use ($currentTokenId) {
                return [
                    'id' => $token->id,
                    'device_name' => $token->name,
                    'abilities' => $token->abilities ?? ['*'],
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                    'expires_at' => $token->expires_at?->toIso8601String(),
                    'created_at' => $token->created_at?->toIso8601String(),
                    'is_current' => $currentTokenId !== null && $token->id === $currentTokenId,
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $sessions,
        ]);
    }

    /**
     * Revoke a specific active device session token owned by the user.
     */
    public function revokeSession(Request $request, int $tokenId): Response|JsonResponse
    {
        $token = PersonalAccessToken::find($tokenId);

        if (! $token) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sesi perangkat tidak ditemukan.',
            ], 404);
        }

        if ((int) $token->tokenable_id !== (int) $request->user()->id || $token->tokenable_type !== User::class) {
            return response()->json([
                'status' => 'forbidden',
                'message' => 'Anda tidak memiliki akses untuk mencabut sesi perangkat ini.',
            ], 403);
        }

        $token->delete();

        return response()->noContent();
    }

    /**
     * Revoke all active device sessions across all devices.
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $revokedCount = $request->user()->tokens()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Seluruh sesi perangkat aktif berhasil dicabut.',
            'data' => [
                'revoked_count' => $revokedCount,
            ],
        ]);
    }

    protected function resolveDeviceName(Request $request): string
    {
        $deviceName = trim((string) $request->input('device_name', ''));

        if ($deviceName !== '') {
            return mb_substr($deviceName, 0, 255);
        }

        $userAgent = trim((string) $request->userAgent());

        return $userAgent !== '' ? mb_substr($userAgent, 0, 100) : 'auth-token';
    }
}

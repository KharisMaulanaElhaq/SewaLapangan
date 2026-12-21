<?php

use App\Http\Controllers\Api\v1\Admin\AdminController;
use App\Http\Controllers\Api\v1\AuthController;
use App\Http\Controllers\Api\v1\BookingController;
use App\Http\Controllers\Api\v1\CourtController;
use App\Http\Controllers\Api\v1\NotificationController;
use App\Http\Controllers\Api\v1\PaymentWebhookController;
use App\Http\Controllers\Api\v1\Pengelola\ManageCourtController;
use App\Http\Controllers\Api\v1\Pengelola\ManageVenueController;
use App\Http\Controllers\Api\v1\Pengelola\ManageVoucherController;
use App\Http\Controllers\Api\v1\SparringController;
use App\Http\Controllers\Api\v1\VenueController;
use App\Http\Controllers\Api\v1\VenueReviewController;
use App\Http\Controllers\Api\v1\VoucherController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes v1 - Platform Booking Lapangan Olahraga
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // --- Authentication (Public & Protected) ---
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth-strict')->group(function () {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login', [AuthController::class, 'login']);
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::match(['put', 'patch'], 'me', [AuthController::class, 'updateProfile']);
            Route::match(['put', 'patch'], 'profile', [AuthController::class, 'updateProfile']);
            Route::post('logout', [AuthController::class, 'logout']);

            // Active Sanctum device session management
            Route::get('sessions', [AuthController::class, 'sessions']);
            Route::delete('sessions/{tokenId}', [AuthController::class, 'revokeSession'])->whereNumber('tokenId');
            Route::post('logout-all', [AuthController::class, 'logoutAll']);
        });
    });

    // --- Singleton /me (OpenAPI v1 standard) ---
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::match(['put', 'patch'], 'me', [AuthController::class, 'updateProfile']);
    });

    // --- Public Discovery & Availability (Supports GET and POST with JSON Body) ---
    Route::middleware('throttle:api-public')->group(function () {
        Route::match(['get', 'post'], 'venues', [VenueController::class, 'index']);
        Route::match(['get', 'post'], 'venues/search', [VenueController::class, 'index']);
        Route::get('venues/{id}', [VenueController::class, 'show']);
        Route::get('venues/{id}/reviews', [VenueReviewController::class, 'index']);
        Route::match(['get', 'post'], 'courts/{id}/availability', [CourtController::class, 'availability']);
    });

    // --- Public Sparring / Open Match Catalog ---
    Route::get('sparrings', [SparringController::class, 'index']);
    Route::get('sparrings/{id}', [SparringController::class, 'show']);

    // --- Payment Webhook (Public Gateway Signature Validated) ---
    Route::post('payments/webhook/{provider?}', [PaymentWebhookController::class, 'handleWebhook']);
    Route::post('payments/simulate', [PaymentWebhookController::class, 'simulate']); // Sandbox testing helper

    // --- Authenticated User Operations ---
    Route::middleware('auth:sanctum')->group(function () {

        // In-App Notifications Inbox
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->whereNumber('id');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);

        // Penyewa / Pengelola / Admin Booking Operations
        Route::get('bookings', [BookingController::class, 'index']);
        Route::get('bookings/{id}', [BookingController::class, 'show']);
        Route::post('bookings', [BookingController::class, 'store'])->middleware('throttle:booking-action');
        Route::post('bookings/{id}/cancel', [BookingController::class, 'cancel']);
        Route::post('bookings/{id}/pay', [BookingController::class, 'pay'])->middleware('throttle:booking-action');
        Route::post('bookings/{id}/pay-remaining', [BookingController::class, 'payRemaining'])->middleware('throttle:booking-action');
        Route::post('bookings/{id}/review', [VenueReviewController::class, 'store']);

        // Voucher promo validation / discount simulation before checkout
        Route::post('vouchers/validate', [VoucherController::class, 'validateCode']);

        // Sparring / Open Match Host & Participant Operations
        Route::post('bookings/{id}/sparring', [SparringController::class, 'store']);
        Route::post('sparrings/{id}/join', [SparringController::class, 'join']);
        Route::patch('sparrings/{id}/participants/{pid}', [SparringController::class, 'decideParticipant']);
        Route::patch('sparrings/{id}/close', [SparringController::class, 'close']);

        // --- Pengelola (Venue Owner) Management ---
        Route::prefix('manage')->middleware('role:pengelola,admin')->group(function () {
            // Venue CRUD
            Route::get('venues', [ManageVenueController::class, 'index']);
            Route::post('venues', [ManageVenueController::class, 'store']);
            Route::put('venues/{id}', [ManageVenueController::class, 'update']);
            Route::delete('venues/{id}', [ManageVenueController::class, 'destroy']);

            // Court & Schedule CRUD
            Route::post('courts', [ManageCourtController::class, 'store']);
            Route::put('courts/{id}', [ManageCourtController::class, 'update']);
            Route::delete('courts/{id}', [ManageCourtController::class, 'destroy']);

            Route::post('prices', [ManageCourtController::class, 'storePrice']);
            Route::delete('prices/{id}', [ManageCourtController::class, 'destroyPrice']);

            Route::post('blocks', [ManageCourtController::class, 'storeBlock']);
            Route::delete('blocks/{id}', [ManageCourtController::class, 'destroyBlock']);

            // Voucher / Kode Promo Management
            Route::get('vouchers', [ManageVoucherController::class, 'index']);
            Route::post('vouchers', [ManageVoucherController::class, 'store']);
            Route::patch('vouchers/{id}', [ManageVoucherController::class, 'update']);
            Route::delete('vouchers/{id}', [ManageVoucherController::class, 'destroy']);

            // Booking Operational Status (COMPLETED / NO_SHOW) & Review Reply
            Route::patch('bookings/{id}/status', [ManageCourtController::class, 'updateBookingStatus']);
            Route::patch('reviews/{id}/reply', [VenueReviewController::class, 'reply']);
        });

        // --- Admin Platform Management ---
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('users', [AdminController::class, 'users']);
            Route::patch('users/{id}/verify', [AdminController::class, 'verifyPengelola']);
            Route::get('transactions', [AdminController::class, 'transactions']);
            Route::get('webhook-logs', [AdminController::class, 'webhookLogs']);
            Route::delete('reviews/{id}', [VenueReviewController::class, 'destroy']);
        });
    });
});

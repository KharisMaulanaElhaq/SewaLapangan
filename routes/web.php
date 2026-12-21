<?php

use App\Http\Controllers\Api\v1\BookingController as ApiBookingController;
use App\Http\Controllers\Api\v1\VoucherController as ApiVoucherController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BookingController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DocsController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\SparringController;
use App\Http\Controllers\Web\VenueController;
use App\Http\Controllers\Web\VenueReviewController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - Platform Booking Lapangan Olahraga
|--------------------------------------------------------------------------
*/

// Public Discovery & Documentation
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/venues/{id}', [VenueController::class, 'show'])->name('venues.show');
Route::get('/sparrings', [SparringController::class, 'index'])->name('sparrings.index');
Route::get('/sparrings/{id}', [SparringController::class, 'show'])->name('sparrings.show');
Route::get('/docs', [DocsController::class, 'index'])->name('docs');
Route::get('/docs/postman', [DocsController::class, 'postman'])->name('docs.postman');
Route::get('/docs/openapi.yaml', [DocsController::class, 'openapi'])->name('docs.openapi');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Customer / Authenticated Bookings
Route::middleware('auth')->group(function () {
    // User Profile Management & Active Sessions
    Route::get('/profile', [AuthController::class, 'showProfile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::delete('/profile/sessions/{tokenId}', [AuthController::class, 'revokeSession'])->whereNumber('tokenId')->name('profile.sessions.revoke');
    Route::post('/profile/sessions/logout-all', [AuthController::class, 'logoutAllSessions'])->name('profile.sessions.logout-all');

    // In-App Notifications
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->whereNumber('id')->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    Route::post('/venues/book', [VenueController::class, 'book'])->name('venues.book');
    Route::get('/booking/{id}', [BookingController::class, 'checkout'])->name('booking.checkout');
    Route::get('/my-bookings', [BookingController::class, 'myBookings'])->name('my.bookings');
    Route::post('/booking/{id}/cancel', [BookingController::class, 'cancel'])->name('booking.cancel');

    // Voucher promo check (checkout) & pelunasan sisa DP (JSON, reuse API v1 logic with web session)
    Route::post('/vouchers/validate', [ApiVoucherController::class, 'validateCode'])->name('vouchers.validate');
    Route::post('/booking/{id}/pay-remaining', [ApiBookingController::class, 'payRemaining'])->name('booking.pay-remaining');

    // Sparring / Open Match Actions
    Route::post('/bookings/{id}/sparring', [SparringController::class, 'store'])->name('sparrings.store');
    Route::post('/sparrings/{id}/join', [SparringController::class, 'join'])->name('sparrings.join');
    Route::patch('/sparrings/{id}/participants/{pid}', [SparringController::class, 'decideParticipant'])->name('sparrings.participants.decide');
    Route::patch('/sparrings/{id}/close', [SparringController::class, 'close'])->name('sparrings.close');

    // Verified Venue Reviews & Owner Reply (Fitur 1 - TYO)
    Route::post('/bookings/{id}/review', [VenueReviewController::class, 'store'])->name('reviews.store');
    Route::patch('/reviews/{id}/reply', [VenueReviewController::class, 'reply'])->middleware('role:pengelola,admin')->name('reviews.reply');
    Route::delete('/reviews/{id}', [VenueReviewController::class, 'destroy'])->middleware('role:admin')->name('reviews.destroy');

    // Pengelola Dashboard
    Route::prefix('dashboard/pengelola')->middleware('role:pengelola,admin')->group(function () {
        Route::get('/', [DashboardController::class, 'pengelola'])->name('pengelola.dashboard');
        Route::patch('/bookings/{id}/status', [DashboardController::class, 'updateBookingStatus'])->name('pengelola.booking.status');
        Route::post('/blocks', [DashboardController::class, 'storeBlock'])->name('pengelola.block.store');
        Route::post('/venues', [DashboardController::class, 'storeVenue'])->name('pengelola.venue.store');
        Route::put('/venues/{id}', [DashboardController::class, 'updateVenue'])->name('pengelola.venue.update');
        Route::delete('/venues/{id}', [DashboardController::class, 'destroyVenue'])->name('pengelola.venue.destroy');
        Route::post('/courts', [DashboardController::class, 'storeCourt'])->name('pengelola.court.store');
        Route::put('/courts/{id}', [DashboardController::class, 'updateCourt'])->name('pengelola.court.update');
        Route::delete('/courts/{id}', [DashboardController::class, 'destroyCourt'])->name('pengelola.court.destroy');
        Route::post('/prices', [DashboardController::class, 'storePrice'])->name('pengelola.price.store');
        Route::delete('/prices/{id}', [DashboardController::class, 'destroyPrice'])->name('pengelola.price.destroy');
        Route::post('/vouchers', [DashboardController::class, 'storeVoucher'])->name('pengelola.voucher.store');
        Route::patch('/vouchers/{id}/toggle', [DashboardController::class, 'toggleVoucher'])->name('pengelola.voucher.toggle');
        Route::delete('/vouchers/{id}', [DashboardController::class, 'destroyVoucher'])->name('pengelola.voucher.destroy');
    });

    // Admin Dashboard
    Route::prefix('dashboard/admin')->middleware('role:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'admin'])->name('admin.dashboard');
        Route::post('/pengelola/{id}/verify', [DashboardController::class, 'verifyPengelola'])->name('admin.pengelola.verify');
    });
});

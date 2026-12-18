<?php

use App\Http\Controllers\Web\AdminEventController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BookingController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DocsController;
use App\Http\Controllers\Web\EventController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\ManageEventController;
use App\Http\Controllers\Web\VenueController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - Platform Booking Lapangan Olahraga
|--------------------------------------------------------------------------
*/

// Public Discovery & Documentation
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/venues/{id}', [VenueController::class, 'show'])->name('venues.show');
Route::get('/events', [EventController::class, 'index'])->name('events.index');
Route::get('/events/{slug}', [EventController::class, 'show'])->name('events.show');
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
    // User Profile Management
    Route::get('/profile', [AuthController::class, 'showProfile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');

    Route::post('/venues/book', [VenueController::class, 'book'])->name('venues.book');
    Route::get('/booking/{id}', [BookingController::class, 'checkout'])->name('booking.checkout');
    Route::get('/my-bookings', [BookingController::class, 'myBookings'])->name('my.bookings');
    Route::post('/booking/{id}/cancel', [BookingController::class, 'cancel'])->name('booking.cancel');

    // Event Participant Routes (Login Required)
    Route::post('/events/{id}/register', [EventController::class, 'register'])->name('events.register');
    Route::get('/my-events', [EventController::class, 'myEvents'])->name('my.events');
    Route::get('/event-registrations/{id}/checkout', [EventController::class, 'checkout'])->name('event.registrations.checkout');
    Route::post('/event-registrations/{id}/simulate-pay', [EventController::class, 'simulatePay'])->name('event.registrations.simulate_pay');
    Route::post('/event-registrations/{id}/cancel', [EventController::class, 'cancelRegistration'])->name('event.registrations.cancel');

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

        // Pengelola Event & Tournament Management
        Route::get('/events', [ManageEventController::class, 'index'])->name('pengelola.events.index');
        Route::post('/events', [ManageEventController::class, 'store'])->name('pengelola.events.store');
        Route::get('/events/{id}', [ManageEventController::class, 'manage'])->name('pengelola.events.manage');
        Route::post('/events/{id}/submit-review', [ManageEventController::class, 'submitReview'])->name('pengelola.events.submit_review');
        Route::patch('/events/{id}/status', [ManageEventController::class, 'updateStatus'])->name('pengelola.events.status');
        Route::patch('/event-registrations/{registrationId}/refund', [ManageEventController::class, 'markRefunded'])->name('pengelola.events.refund');
        Route::post('/events/{id}/matches', [ManageEventController::class, 'storeMatch'])->name('pengelola.events.matches.store');
        Route::post('/events/{id}/matches/generate', [ManageEventController::class, 'generateMatches'])->name('pengelola.events.matches.generate');
        Route::patch('/event-matches/{matchId}', [ManageEventController::class, 'updateMatch'])->name('pengelola.events.matches.update');
        Route::delete('/event-matches/{matchId}', [ManageEventController::class, 'destroyMatch'])->name('pengelola.events.matches.destroy');
    });

    // Admin Dashboard
    Route::prefix('dashboard/admin')->middleware('role:admin')->group(function () {
        Route::get('/', [DashboardController::class, 'admin'])->name('admin.dashboard');
        Route::post('/pengelola/{id}/verify', [DashboardController::class, 'verifyPengelola'])->name('admin.pengelola.verify');
        Route::post('/events/{id}/approve', [AdminEventController::class, 'approve'])->name('admin.events.approve');
        Route::post('/events/{id}/reject', [AdminEventController::class, 'reject'])->name('admin.events.reject');
    });
});

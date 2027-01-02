<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Hub\DesktopController;
use App\Http\Controllers\Hub\SetupController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\Site\AccountController;
use App\Http\Controllers\Site\AvailabilityController;
use App\Http\Controllers\Site\BookingController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\LiveController;
use App\Http\Controllers\Site\MemberLoginController;
use App\Http\Controllers\Site\MenuController;
use App\Livewire\Counter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The website opens on the tables. The club PC opens on the counter.
Route::get('/', HomeController::class)->name('home');

// Customer pages live on the website only; the club PC runs the counter.
Route::middleware('mode:cloud')->group(function () {
    // The tables were here for a while: links to them still work.
    Route::get('/book', fn (Request $request) => redirect()->route('home', $request->only('book')));
    Route::get('/menu', MenuController::class)->name('menu');
    Route::view('/privacy', 'site.privacy')->name('privacy');

    // Members sign in with their number and the code the club gave them, apart from staff logins.
    Route::controller(MemberLoginController::class)->prefix('member')->group(function () {
        Route::get('/login', 'create')->name('member.login');
        Route::post('/login', 'store')->middleware('throttle:30,1');
        Route::post('/logout', 'destroy')->name('member.logout');
    });

    Route::get('/account', AccountController::class)->name('member.account');

    // The booking site's JSON endpoints and the customer's booking page.
    Route::get('/api/live', LiveController::class)->name('api.live');
    Route::get('/api/availability', AvailabilityController::class)->name('api.availability');
    Route::post('/api/bookings', [BookingController::class, 'store'])->middleware('throttle:bookings')->name('api.bookings');

    Route::controller(BookingController::class)->where(['code' => 'SP-[2-9A-HJKMNP-Z]{4}'])->group(function () {
        Route::get('/b/{code}', 'show')->name('booking.show');
        Route::post('/b/{code}/cancel', 'cancel')->middleware('throttle:20,1')->name('booking.cancel');
        Route::get('/b/{code}/calendar.ics', 'calendar')->name('booking.ics');
    });
});

Route::get('/i/{token}', [InvoiceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->name('invoice');

// First run on the club PC.
Route::middleware(['mode:hub', 'guest'])->group(function () {
    Route::get('/setup', [SetupController::class, 'create'])->name('hub.setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // The counter window asks the club PC to open a link, or to close the app.
    Route::middleware(['mode:hub', 'club.member'])->prefix('hub')->controller(DesktopController::class)->group(function () {
        Route::post('/open', 'open')->middleware('throttle:30,1')->name('hub.open');
        Route::post('/quit', 'quit')->middleware('can:use-owner-pages')->name('hub.quit');
    });

    Route::middleware('club.member')->group(function () {
        Route::get('/counter', Counter::class)->name('counter');
    });
});

<?php

use App\Http\Controllers\Hub\PairController;
use App\Http\Controllers\Hub\PhoneBookingController;
use App\Http\Controllers\Hub\SnapshotController;
use App\Http\Controllers\Hub\SyncController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

/*
| The club PC talks to the website here. Only the website answers: on the
| PC itself these routes are 404.
*/

Route::middleware('mode:cloud')->prefix('hub')->group(function () {
    Route::post('pair', [PairController::class, 'store'])->middleware('throttle:hub-pair');

    Route::middleware(['hub.auth', 'throttle:hub'])->group(function () {
        Route::get('ping', [PairController::class, 'ping']);
        Route::get('snapshot', SnapshotController::class);
        Route::post('sync', SyncController::class);
        Route::post('bookings', PhoneBookingController::class);
    });
});

// Meta's reports on the club's WhatsApp messages, and replies to them.
Route::middleware('mode:cloud')->controller(WhatsAppWebhookController::class)->group(function () {
    Route::get('whatsapp', 'verify');
    Route::post('whatsapp', 'store');
});

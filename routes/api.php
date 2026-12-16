<?php

use App\Http\Controllers\Hub\PairController;
use Illuminate\Support\Facades\Route;

/*
| The club PC talks to the website here. Only the website answers: on the
| PC itself these routes are 404.
*/

Route::middleware('mode:cloud')->prefix('hub')->group(function () {
    Route::post('pair', [PairController::class, 'store'])->middleware('throttle:hub-pair');

    Route::middleware(['hub.auth', 'throttle:hub'])->group(function () {
        Route::get('ping', [PairController::class, 'ping']);
    });
});

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PromoController;

Route::prefix('promo')->group(function () {
    Route::get('/', [PromoController::class, 'index']);
    Route::get('/{id}', [PromoController::class, 'show']);
    Route::post('/', [PromoController::class, 'store']);
    Route::put('/{id}', [PromoController::class, 'update']);
    Route::delete('/{id}', [PromoController::class, 'destroy']);
    Route::post('/validate', [PromoController::class, 'validatePromo']);
});
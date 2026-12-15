<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ImageController;
use Illuminate\Support\Facades\Route;

// URLs are prefixed with /api by the framework (bootstrap/app.php);
// route names are prefixed with "api." here.
Route::name('api.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('register', 'register')->name('register');
            Route::post('login', 'login')->name('login');
        });

        Route::post('logout', 'logout')->middleware('auth:sanctum')->name('logout');
    });

    // index, store, show and destroy. Images are never edited, so there is
    // no update route.
    Route::apiResource('images', ImageController::class)
        ->except('update')
        ->middleware('auth:sanctum')
        ->middlewareFor('store', 'throttle:uploads');
});

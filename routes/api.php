<?php

use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\MediaFileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::get('/files', [MediaController::class, 'index'])->name('api.v1.media.index');
    Route::get('/files/{media}', [MediaController::class, 'show'])->name('api.v1.media.show');
    Route::post('/files', [MediaController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.v1.media.store');
});

Route::get('/files/{media}', MediaFileController::class)->name('media.show');

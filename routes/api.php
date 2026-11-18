<?php

use App\Http\Controllers\Api\MediaExperienceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function (): void {
    Route::post('/store-media-experience', [MediaExperienceController::class, 'store'])->name('store-media-experience');
    Route::get('/get-media-experience-data', [MediaExperienceController::class, 'show'])->name('get-media-experience-data');
});

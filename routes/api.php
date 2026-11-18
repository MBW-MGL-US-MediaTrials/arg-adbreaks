<?php

use App\Http\Controllers\Api\MediaExperienceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function (): void {
    Route::post('/store-media-experience-parameters', [MediaExperienceController::class, 'store'])->name('store-media-experience-parameters');
    Route::get('/get-media-experience-results', [MediaExperienceController::class, 'show'])->name('get-media-experience-results');
});

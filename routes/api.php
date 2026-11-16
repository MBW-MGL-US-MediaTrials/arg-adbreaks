<?php

use App\Http\Controllers\Api\MediaExperienceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function (): void {
    Route::post('/media-experiences', [MediaExperienceController::class, 'store'])->name('media-experiences.store');
    Route::get('/pause-creative-stats', [MediaExperienceController::class, 'stats'])->name('pause-creative-stats');
});

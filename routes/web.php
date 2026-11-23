<?php

use App\Http\Controllers\Dev\CatalogController;
use App\Http\Controllers\Dev\CatalogSyncController;
use App\Http\Controllers\Dev\ContentThumbnailCandidateController;
use App\Http\Controllers\Dev\ContentThumbnailController;
use App\Http\Controllers\Dev\CreativeBreakController;
use App\Http\Controllers\Dev\CreativePodController;
use App\Http\Controllers\Dev\CreativePodLineupController;
use App\Http\Controllers\Dev\ExperienceDefaultsController;
use App\Http\Controllers\Dev\PauseCreativeApprovalController;
use App\Http\Controllers\Dev\PauseCreativeController;
use App\Http\Controllers\Dev\RespondentController;
use App\Http\Controllers\Dev\SchedulePreviewController;
use App\Http\Controllers\Dev\SurveyReturnSettingsController;
use App\Http\Controllers\Dev\TestCellController;
use App\Http\Controllers\NuevoLicenseController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\Respondent\PauseCreativeAppearanceController;
use App\Http\Controllers\Respondent\PlaybackEventController;
use App\Http\Controllers\Respondent\SurveyReturnController;
use App\Http\Controllers\Respondent\WatchController;
use App\Http\Controllers\StudyImageController;
use App\Http\Controllers\VersionController;
use App\Http\Middleware\RequireLocalEnvironment;
use App\Http\Middleware\RequireStaffAccess;
use App\Support\StudyImage;
use Illuminate\Support\Facades\Route;

Route::middleware(RequireLocalEnvironment::class)->group(function (): void {
    Route::get('/', PortalController::class)->name('home');
    Route::view('/respondent', 'portal.respondent')->name('respondent.index');
});

Route::view('/admin', 'portal.admin')
    ->middleware(RequireStaffAccess::class.':local')
    ->name('admin.index');

Route::get('/version', VersionController::class)->name('version');

Route::get('/nuevo/license', NuevoLicenseController::class)->name('nuevo.license');

Route::get('/study-images/{collection}', StudyImageController::class)
    ->whereIn('collection', [StudyImage::PauseCreatives, StudyImage::ContentThumbnails])
    ->name('study-images.show');

Route::prefix('experience')->name('respondent.')->group(function (): void {
    Route::get('/', [WatchController::class, 'show'])->name('experience');
    Route::post('/events', [PlaybackEventController::class, 'store'])->name('events');
    Route::post('/pause-creative', PauseCreativeAppearanceController::class)->name('pause-creative');
    Route::post('/return', SurveyReturnController::class)->name('return');
    Route::view('/complete', 'respondent.finished', ['returned' => true])->name('complete');
});

Route::prefix('dev')
    ->name('dev.')
    ->middleware(RequireStaffAccess::class)
    ->group(function (): void {
        Route::get('/', [ExperienceDefaultsController::class, 'index'])->name('index');
        Route::patch('/experience-defaults', [ExperienceDefaultsController::class, 'update'])->name('experience-defaults.update');
        Route::patch('/survey-return', SurveyReturnSettingsController::class)->name('survey-return.update');

        Route::prefix('catalog')
            ->name('catalog.')
            ->group(function (): void {
                Route::get('/', [CatalogController::class, 'index'])->name('index');
                Route::patch('/assets/{mediaAsset}', [CatalogController::class, 'update'])->name('update');
                Route::post('/assets/{mediaAsset}/thumbnail', [ContentThumbnailController::class, 'store'])->name('thumbnail.store');
                Route::delete('/assets/{mediaAsset}/thumbnail', [ContentThumbnailController::class, 'destroy'])->name('thumbnail.destroy');
                Route::post('/content/{content}/thumbnails', [ContentThumbnailCandidateController::class, 'store'])->name('content-thumbnails.store');
                Route::patch('/content-thumbnails/{contentThumbnail}/assign', [ContentThumbnailCandidateController::class, 'assign'])->name('content-thumbnails.assign');
                Route::delete('/content-thumbnails/{contentThumbnail}', [ContentThumbnailCandidateController::class, 'destroy'])->name('content-thumbnails.destroy');
                Route::post('/sync-runs', [CatalogSyncController::class, 'store'])->name('sync-runs.store');
                Route::get('/sync-runs/{mediaSyncRun}', [CatalogSyncController::class, 'show'])->name('sync-runs.show');
            });

        Route::prefix('creative-breaks')
            ->name('creative-breaks.')
            ->scopeBindings()
            ->group(function (): void {
                Route::get('/', [CreativeBreakController::class, 'index'])->name('index');
                Route::post('/{mediaAsset}', [CreativeBreakController::class, 'store'])->name('store');
                Route::patch('/{mediaAsset}/{creativeBreak}', [CreativeBreakController::class, 'update'])->name('update');
                Route::delete('/{mediaAsset}/{creativeBreak}', [CreativeBreakController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('creative-pods')
            ->name('creative-pods.')
            ->group(function (): void {
                Route::get('/', [CreativePodController::class, 'index'])->name('index');
                Route::post('/', [CreativePodController::class, 'store'])->name('store');
                Route::put('/{creativePod}', [CreativePodController::class, 'update'])->name('update');
                Route::delete('/{creativePod}', [CreativePodController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('creative-pod-lineups')
            ->name('creative-pod-lineups.')
            ->group(function (): void {
                Route::get('/', [CreativePodLineupController::class, 'index'])->name('index');
                Route::post('/', [CreativePodLineupController::class, 'store'])->name('store');
                Route::put('/{creativePodLineup}', [CreativePodLineupController::class, 'update'])->name('update');
                Route::delete('/{creativePodLineup}', [CreativePodLineupController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('pause-creatives')
            ->name('pause-creatives.')
            ->group(function (): void {
                Route::get('/', [PauseCreativeController::class, 'index'])->name('index');
                Route::post('/', [PauseCreativeController::class, 'store'])->name('store');
                Route::patch('/{pauseCreative}', [PauseCreativeController::class, 'update'])->name('update');
                Route::delete('/{pauseCreative}', [PauseCreativeController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('pause-creative-approval')
            ->name('pause-creative-approval.')
            ->group(function (): void {
                Route::get('/', [PauseCreativeApprovalController::class, 'index'])->name('index');
                Route::patch('/{option}', [PauseCreativeApprovalController::class, 'apply'])->name('apply');
            });

        Route::prefix('test-cells')
            ->name('test-cells.')
            ->group(function (): void {
                Route::get('/', [TestCellController::class, 'index'])->name('index');
                Route::post('/', [TestCellController::class, 'store'])->name('store');
                Route::put('/{testCell}', [TestCellController::class, 'update'])->name('update');
                Route::delete('/{testCell}', [TestCellController::class, 'destroy'])->name('destroy');
            });

        Route::get('/preview', [SchedulePreviewController::class, 'index'])->name('schedule-preview.index');
        Route::get('/api-testing', [RespondentController::class, 'index'])->name('api-testing.index');
    });

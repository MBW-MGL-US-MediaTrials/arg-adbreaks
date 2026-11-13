<?php

use App\Http\Middleware\AuthenticateInternalUser;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(AuthenticateInternalUser::class)
    ->prefix('dev')
    ->name('dev.')
    ->group(function (): void {
        Route::view('/', 'dev.index')->name('index');
    });

<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth.basic')
    ->prefix('dev')
    ->name('dev.')
    ->group(function (): void {
        Route::view('/', 'dev.index')->name('index');
    });

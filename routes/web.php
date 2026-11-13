<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('dev')
    ->name('dev.')
    ->group(function (): void {
        Route::view('/', 'dev.index')->name('index');
    });

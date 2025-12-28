<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () { return view('home'); })->name('home');
Route::get('/privacy', function () { return view('privacy'); })->name('privacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

Route::view('/privacy', 'privacy')->name('privacy');

require __DIR__.'/settings.php';

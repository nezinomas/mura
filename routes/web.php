<?php

use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::view('/rules', 'rules')->name('rules');
Route::get('/search', [SearchController::class, 'index'])->name('search.index');

// The Correspondence Routes
Route::get('/correspondence', [CorrespondenceController::class, 'create'])->name('correspondence.create');
// Caps every post, bots included; the controller separately caps letters actually sent.
Route::post('/correspondence', [CorrespondenceController::class, 'store'])
    ->middleware('throttle:10,60')
    ->name('correspondence.store');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('quotes', QuoteController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy']);

    Route::post('quotes/{quote}/grab', [QuoteController::class, 'grab'])->name('quotes.grab');
    Route::delete('quotes/{quote}/ungrab', [QuoteController::class, 'ungrab'])->name('quotes.ungrab');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show');

require __DIR__.'/auth.php';

Route::get('/{user:name}/feed', [UserController::class, 'feed'])->name('users.feed');
Route::get('/{user:name}', [UserController::class, 'show'])->name('users.show');

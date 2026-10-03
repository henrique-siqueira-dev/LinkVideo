<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ClientLinkController;
use App\Http\Controllers\ClientViewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

// Tela pública dos links de cliente (sem login).
Route::prefix('assistir/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('/', [ClientViewController::class, 'show'])->middleware('throttle:60,1')->name('client.show');
    Route::post('/', [ClientViewController::class, 'claim'])->middleware('throttle:20,1')->name('client.claim');
    Route::get('video', [ClientViewController::class, 'stream'])->name('client.stream');
    Route::get('capa', [ClientViewController::class, 'cover'])->name('client.cover');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('videos/{video}/stream', [MediaController::class, 'stream'])->name('videos.stream');
    Route::get('videos/{video}/cover', [MediaController::class, 'cover'])->name('videos.cover');

    Route::middleware('master')->group(function () {
        Route::resource('videos', VideoController::class)->except('show');
        Route::post('uploads/chunk', [UploadController::class, 'chunk'])->name('uploads.chunk');

        Route::get('videos/{video}/links', [ClientLinkController::class, 'index'])->name('videos.links.index');
        Route::post('videos/{video}/links', [ClientLinkController::class, 'store'])->name('videos.links.store');
        Route::post('links/{link}/liberar', [ClientLinkController::class, 'release'])->name('links.release');
        Route::delete('links/{link}', [ClientLinkController::class, 'destroy'])->name('links.destroy');
    });
});

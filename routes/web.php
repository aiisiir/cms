<?php

use App\Http\Controllers\{MediaController, PageController};
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public pages send no cookie and start no session: faster, cache-friendly, and bots do not fill the sessions table.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, AddQueuedCookiesToResponse::class, EncryptCookies::class])->group(function (): void {
    Route::get('/', [PageController::class, 'root'])->name('root');
    Route::get('/media/{id}/{file?}', [MediaController::class, 'show'])->whereNumber('id')->name('media');
    Route::get('/{language}/{slug?}', [PageController::class, 'show'])->where(['language' => '[a-z]{2,3}', 'slug' => '[^/]+'])->name('page');
});

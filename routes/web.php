<?php

use App\Http\Controllers\Admin\{DashboardController, LoginController, PageAdminController, PageLayoutController};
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

// The panel: normal web stack (session, CSRF). Every screen except the login needs a signed-in, active user.
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [LoginController::class, 'form'])->middleware('guest')->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware(['guest', 'throttle:admin-login']);

    Route::middleware('auth')->group(function (): void {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::middleware('can:pages.manage')->group(function (): void {
            Route::get('pages', [PageAdminController::class, 'index'])->name('pages');
            Route::get('pages/create', [PageAdminController::class, 'create'])->name('pages.create');
            Route::post('pages', [PageAdminController::class, 'store'])->name('pages.store');
            Route::get('pages/{page}/edit', [PageAdminController::class, 'edit'])->whereNumber('page')->name('pages.edit');
            Route::put('pages/{page}', [PageAdminController::class, 'update'])->whereNumber('page')->name('pages.update');

            Route::prefix('pages/{page}/layout')->whereNumber(['page', 'placement'])->name('pages.layout')->group(function (): void {
                Route::get('/', [PageLayoutController::class, 'show']);
                Route::post('/', [PageLayoutController::class, 'store'])->name('.store');
                Route::put('/', [PageLayoutController::class, 'reorder'])->name('.reorder');
                Route::delete('{placement}', [PageLayoutController::class, 'destroy'])->name('.destroy');
                Route::post('{placement}/move', [PageLayoutController::class, 'move'])->name('.move');
            });
        });
    });
});

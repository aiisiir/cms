<?php

use App\Http\Controllers\Admin\{DashboardController, CategoryAdminController, ErrorLogController, RoleAdminController, UserAdminController, ModuleAdminController, TemplateAdminController, ViewAdminController, LoginController, MediaAdminController, PageAdminController, PageLayoutController, RecordAdminController, TrashController};
use App\Http\Controllers\{AssetController, MediaController, PageController};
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
    Route::get('/assets/{hash}.{ext}', [AssetController::class, 'show'])->where(['hash' => '[a-f0-9]{32}', 'ext' => 'css|js'])->name('asset');
    $segment = ['language' => '[a-z]{2,3}', 'slug' => '[^/]+', 'recordSlug' => '[^/]+'];
    // Every module owns its own archive, content and print pages: the module is always named in the URL.
    $segment += ['module' => '[0-9]+'];
    Route::get('/{language}/{slug}/archive/{module}', [PageController::class, 'archive'])->where($segment)->name('page.archive');
    Route::get('/{language}/{slug}/content/{module}/{recordSlug}', [PageController::class, 'record'])->where($segment)->name('page.record');
    Route::get('/{language}/{slug}/print/{module}/{recordSlug}', [PageController::class, 'print'])->where($segment)->name('page.print');
    Route::get('/{language}/{slug?}', [PageController::class, 'show'])->where(['language' => '[a-z]{2,3}', 'slug' => '[^/]+'])->name('page');
});

// The panel: normal web stack (session, CSRF). Every screen except the login needs a signed-in, active user.
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [LoginController::class, 'form'])->middleware('guest')->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware(['guest', 'throttle:admin-login']);

    Route::middleware('auth')->group(function (): void {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('trash', [TrashController::class, 'index'])->name('trash');
        Route::post('trash/{type}/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id')->name('trash.restore');
        Route::delete('trash/{type}/{id}', [TrashController::class, 'purge'])->whereNumber('id')->name('trash.purge');
        Route::middleware('can:media.manage')->prefix('media')->whereNumber('asset')->name('media')->group(function (): void {
            Route::get('/', [MediaAdminController::class, 'index']);
            Route::post('/', [MediaAdminController::class, 'store'])->name('.store');
            Route::get('picker', [MediaAdminController::class, 'picker'])->name('.picker');
            Route::get('{asset}/edit', [MediaAdminController::class, 'edit'])->name('.edit');
            Route::put('{asset}', [MediaAdminController::class, 'update'])->name('.update');
            Route::delete('{asset}', [MediaAdminController::class, 'destroy'])->name('.destroy');
            Route::delete('{asset}/everywhere', [MediaAdminController::class, 'destroyEverywhere'])->name('.everywhere');
        });

        Route::middleware('can:records.manage')->group(function (): void {
            // {type} = a key of ModuleRegistry (news, link, ...): one record list per type.
            Route::get('records/{type}', [RecordAdminController::class, 'index'])->where('type', '[a-z]+')->name('records');
            Route::get('records/{type}/create', [RecordAdminController::class, 'create'])->where('type', '[a-z]+')->name('records.create');
            Route::post('records/{type}', [RecordAdminController::class, 'store'])->where('type', '[a-z]+')->name('records.store');
            Route::get('records/{record}/edit', [RecordAdminController::class, 'edit'])->whereNumber('record')->name('records.edit');
            Route::put('records/{record}', [RecordAdminController::class, 'update'])->whereNumber('record')->name('records.update');
            Route::delete('records/{record}', [RecordAdminController::class, 'destroy'])->whereNumber('record')->name('records.destroy');
            Route::post('records/{record}/revisions/{version}/restore', [RecordAdminController::class, 'restore'])->whereNumber(['record', 'version'])->name('records.restore');
        });

        Route::middleware('can:diagnostics.view')->group(function (): void {
            Route::get('errors', [ErrorLogController::class, 'index'])->name('errors');
            Route::get('errors/{error}', [ErrorLogController::class, 'show'])->whereNumber('error')->name('errors.show');
        });

        Route::middleware('can:templates.manage')->prefix('templates')->whereNumber('template')->name('templates')->group(function (): void {
            Route::get('/', [TemplateAdminController::class, 'index']);
            Route::get('create', [TemplateAdminController::class, 'create'])->name('.create');
            Route::post('/', [TemplateAdminController::class, 'store'])->name('.store');
            Route::get('{template}/edit', [TemplateAdminController::class, 'edit'])->name('.edit');
            Route::put('{template}', [TemplateAdminController::class, 'update'])->name('.update');
            Route::delete('{template}', [TemplateAdminController::class, 'destroy'])->name('.destroy');
            Route::post('{template}/duplicate', [TemplateAdminController::class, 'duplicate'])->name('.duplicate');
            Route::get('{template}/preview', [TemplateAdminController::class, 'preview'])->name('.preview');
            Route::post('{template}/revisions/{version}/restore', [TemplateAdminController::class, 'restore'])->whereNumber('version')->name('.restore');
        });

        Route::middleware('can:views.manage')->prefix('views')->whereNumber('view')->name('views')->group(function (): void {
            Route::get('/', [ViewAdminController::class, 'index']);
            Route::get('create', [ViewAdminController::class, 'create'])->name('.create');
            Route::post('/', [ViewAdminController::class, 'store'])->name('.store');
            Route::get('{view}/edit', [ViewAdminController::class, 'edit'])->name('.edit');
            Route::put('{view}', [ViewAdminController::class, 'update'])->name('.update');
            Route::delete('{view}', [ViewAdminController::class, 'destroy'])->name('.destroy');
            Route::post('{view}/duplicate', [ViewAdminController::class, 'duplicate'])->name('.duplicate');
            Route::get('{view}/preview', [ViewAdminController::class, 'preview'])->name('.preview');
            Route::post('{view}/revisions/{version}/restore', [ViewAdminController::class, 'restore'])->whereNumber('version')->name('.restore');
        });

        Route::middleware('can:modules.manage')->prefix('modules')->whereNumber('module')->name('modules')->group(function (): void {
            Route::get('/', [ModuleAdminController::class, 'index']);
            Route::get('create', [ModuleAdminController::class, 'create'])->name('.create');
            Route::post('/', [ModuleAdminController::class, 'store'])->name('.store');
            Route::get('{module}/edit', [ModuleAdminController::class, 'edit'])->name('.edit');
            Route::put('{module}', [ModuleAdminController::class, 'update'])->name('.update');
            Route::delete('{module}', [ModuleAdminController::class, 'destroy'])->name('.destroy');
            Route::get('{module}/preview', [ModuleAdminController::class, 'preview'])->name('.preview');
        });

        Route::middleware('can:categories.manage')->prefix('categories')->whereNumber('category')->name('categories')->group(function (): void {
            Route::get('/', [CategoryAdminController::class, 'index']);
            Route::get('create', [CategoryAdminController::class, 'create'])->name('.create');
            Route::post('/', [CategoryAdminController::class, 'store'])->name('.store');
            Route::get('{category}/edit', [CategoryAdminController::class, 'edit'])->name('.edit');
            Route::put('{category}', [CategoryAdminController::class, 'update'])->name('.update');
            Route::delete('{category}', [CategoryAdminController::class, 'destroy'])->name('.destroy');
        });

        Route::middleware('can:users.manage')->prefix('users')->whereNumber('user')->name('users')->group(function (): void {
            Route::get('/', [UserAdminController::class, 'index']);
            Route::get('create', [UserAdminController::class, 'create'])->name('.create');
            Route::post('/', [UserAdminController::class, 'store'])->name('.store');
            Route::get('{user}/edit', [UserAdminController::class, 'edit'])->name('.edit');
            Route::put('{user}', [UserAdminController::class, 'update'])->name('.update');
        });

        Route::middleware('can:roles.manage')->prefix('roles')->whereNumber('role')->name('roles')->group(function (): void {
            Route::get('/', [RoleAdminController::class, 'index']);
            Route::get('create', [RoleAdminController::class, 'create'])->name('.create');
            Route::post('/', [RoleAdminController::class, 'store'])->name('.store');
            Route::get('{role}/edit', [RoleAdminController::class, 'edit'])->name('.edit');
            Route::put('{role}', [RoleAdminController::class, 'update'])->name('.update');
            Route::delete('{role}', [RoleAdminController::class, 'destroy'])->name('.destroy');
        });

        Route::middleware('can:pages.manage')->group(function (): void {
            Route::get('pages', [PageAdminController::class, 'index'])->name('pages');
            Route::get('pages/create', [PageAdminController::class, 'create'])->name('pages.create');
            Route::post('pages', [PageAdminController::class, 'store'])->name('pages.store');
            Route::get('pages/{page}/edit', [PageAdminController::class, 'edit'])->whereNumber('page')->name('pages.edit');
            Route::put('pages/{page}', [PageAdminController::class, 'update'])->whereNumber('page')->name('pages.update');
            Route::get('pages/{page}/preview', [PageAdminController::class, 'preview'])->whereNumber('page')->name('pages.preview');
            Route::delete('pages/{page}', [PageAdminController::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
            Route::post('pages/{page}/revisions/{version}/restore', [PageAdminController::class, 'restore'])->whereNumber(['page', 'version'])->name('pages.restore');

            Route::prefix('pages/{page}/layout')->whereNumber(['page', 'placement'])->name('pages.layout')->group(function (): void {
                Route::get('/', [PageLayoutController::class, 'show']);
                // The layouts of the content and archive pages of this page's modules.
                Route::get('{variant}', [PageLayoutController::class, 'show'])->whereIn('variant', ['content', 'archive'])->name('.variant');
                Route::post('{variant}/independent', [PageLayoutController::class, 'independent'])->whereIn('variant', ['content', 'archive'])->name('.independent');
                Route::delete('{variant}/independent', [PageLayoutController::class, 'reset'])->whereIn('variant', ['content', 'archive'])->name('.reset');
                Route::post('/', [PageLayoutController::class, 'store'])->name('.store');
                Route::put('/', [PageLayoutController::class, 'reorder'])->name('.reorder');
                Route::delete('{placement}', [PageLayoutController::class, 'destroy'])->name('.destroy');
                Route::post('{placement}/move', [PageLayoutController::class, 'move'])->name('.move');
            });
        });
    });
});

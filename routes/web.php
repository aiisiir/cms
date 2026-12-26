<?php

use App\Http\Controllers\Admin\{RecordImportController, DashboardController, FontController, CategoryAdminController, ErrorLogController, RoleAdminController, UserAdminController, ModuleAdminController, TemplateAdminController, ViewAdminController, LoginController, MediaAdminController, PageAdminController, PageLayoutController, RecordAdminController, SettingsController, TrashController, ThemeFolderController};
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
    Route::get('/{language}/{slug?}', [PageController::class, 'show'])->where(['language' => '[a-z]{2,3}', 'slug' => '[^/]+'])->name('page');
});

// The panel: normal web stack (session, CSRF). Every screen except the login needs a signed-in, active user.
Route::prefix('admin')->middleware(\App\Http\Middleware\KeepEmbed::class)->name('admin.')->group(function (): void {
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
            Route::post('modules/{module}/import', [RecordImportController::class, 'store'])->whereNumber('module')->middleware('throttle:20,1')->name('records.import');
            Route::post('records/{record}/duplicate', [RecordAdminController::class, 'duplicate'])->whereNumber('record')->name('records.duplicate');
            Route::delete('records/{record}', [RecordAdminController::class, 'destroy'])->whereNumber('record')->name('records.destroy');
            Route::post('records/{record}/revisions/{version}/restore', [RecordAdminController::class, 'restore'])->whereNumber(['record', 'version'])->name('records.restore');
        });

        Route::middleware('can:settings.manage')->group(function (): void {
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
            // «site-fonts», not «fonts»: public/admin/fonts is a real folder and Apache would answer /admin/fonts with 403.
            Route::get('site-fonts', [FontController::class, 'index'])->name('fonts');
            Route::post('site-fonts', [FontController::class, 'store'])->middleware('throttle:20,1')->name('fonts.store');
            Route::delete('site-fonts/{id}', [FontController::class, 'destroy'])->where('id', '[a-f0-9]{8}')->name('fonts.destroy');
        });

        Route::middleware('can:diagnostics.view')->group(function (): void {
            Route::get('errors', [ErrorLogController::class, 'index'])->name('errors');
            Route::get('errors/{error}', [ErrorLogController::class, 'show'])->whereNumber('error')->name('errors.show');
        });

        Route::middleware('can:templates.manage')->prefix('templates')->whereNumber('template')->name('templates')->group(function (): void {
            Route::get('/', [TemplateAdminController::class, 'index']);
            Route::get('create', [TemplateAdminController::class, 'create'])->name('.create');
            Route::get('theme-name', [TemplateAdminController::class, 'themeName'])->middleware('throttle:60,1')->name('.theme-name');
            Route::post('/', [TemplateAdminController::class, 'store'])->name('.store');
            Route::get('{template}/edit', [TemplateAdminController::class, 'edit'])->name('.edit');
            Route::put('{template}', [TemplateAdminController::class, 'update'])->name('.update');
            Route::delete('{template}', [TemplateAdminController::class, 'destroy'])->name('.destroy');
            Route::post('{template}/duplicate', [TemplateAdminController::class, 'duplicate'])->name('.duplicate');
            Route::get('{template}/preview', [TemplateAdminController::class, 'preview'])->name('.preview');
            Route::post('{template}/revisions/{version}/restore', [TemplateAdminController::class, 'restore'])->whereNumber('version')->name('.restore');
        });

        Route::get('theme-folders', [ThemeFolderController::class, 'index'])->middleware('can:templates.manage')->name('theme-folders');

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
            Route::put('{module}/quick', [ModuleAdminController::class, 'quick'])->name('.quick');
            Route::post('{module}/duplicate', [ModuleAdminController::class, 'duplicate'])->name('.duplicate');
            Route::delete('{module}', [ModuleAdminController::class, 'destroy'])->name('.destroy');
        });

        Route::middleware('can:categories.manage')->prefix('categories')->whereNumber('category')->name('categories')->group(function (): void {
            Route::get('/', [CategoryAdminController::class, 'index']);
            Route::get('create', [CategoryAdminController::class, 'create'])->name('.create');
            Route::post('/', [CategoryAdminController::class, 'store'])->name('.store');
            Route::get('{category}/edit', [CategoryAdminController::class, 'edit'])->name('.edit');
            Route::put('{category}', [CategoryAdminController::class, 'update'])->name('.update');
            Route::post('{category}/duplicate', [CategoryAdminController::class, 'duplicate'])->name('.duplicate');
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
            Route::get('pages/create', [PageAdminController::class, 'create'])->name('pages.create');
            Route::post('pages', [PageAdminController::class, 'store'])->name('pages.store');
            Route::get('pages/{page}/edit', [PageAdminController::class, 'edit'])->whereNumber('page')->name('pages.edit');
            Route::put('pages/{page}', [PageAdminController::class, 'update'])->whereNumber('page')->name('pages.update');
            Route::delete('pages/{page}', [PageAdminController::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
            Route::post('pages/{page}/duplicate', [PageAdminController::class, 'duplicate'])->whereNumber('page')->name('pages.duplicate');
            Route::post('pages/{page}/copy', [PageAdminController::class, 'copy'])->whereNumber('page')->name('pages.copy');
            Route::post('pages/{page}/move', [PageAdminController::class, 'move'])->whereNumber('page')->name('pages.move');
            Route::post('pages/{page}/revisions/{version}/restore', [PageAdminController::class, 'restore'])->whereNumber(['page', 'version'])->name('pages.restore');

            Route::prefix('pages/{page}/layout')->whereNumber(['page', 'placement'])->name('pages.layout')->group(function (): void {
                Route::get('/', [PageLayoutController::class, 'show']);
                Route::post('/', [PageLayoutController::class, 'store'])->name('.store');
                Route::put('/', [PageLayoutController::class, 'reorder'])->name('.reorder');
                Route::put('template', [PageLayoutController::class, 'template'])->name('.template');
                Route::delete('{placement}', [PageLayoutController::class, 'destroy'])->name('.destroy');
                Route::post('{placement}/duplicate', [PageLayoutController::class, 'duplicate'])->name('.duplicate');
                Route::post('{placement}/move', [PageLayoutController::class, 'move'])->name('.move');
            });
        });
    });
});

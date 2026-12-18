<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // Global (not the "web" group) so that 404 pages carry the security headers too.
        $middleware->append(SecurityHeaders::class);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every unhandled error gets a reference code and a row in error_logs (see App\Support\Diag).
        $exceptions->reportable(fn (\Throwable $e) => App\Support\Diag::report($e))->stop();
        // A body bigger than PHP's post_max_size arrives empty (so no CSRF token): say what happened instead of "page expired".
        $exceptions->render(fn (\Illuminate\Http\Exceptions\PostTooLargeException $e) => response('<!doctype html><meta charset="utf-8"><title>حجم زیاد</title><p dir="rtl">حجم فایل‌های ارسالی از محدودیت PHP این سرور (post_max_size = '.e(ini_get('post_max_size')).') بیشتر بود و چیزی ذخیره نشد. حجم را کم کنید یا این مقدار را در تنظیمات هاست بالا ببرید.</p><p dir="rtl"><a href="/admin">بازگشت به پنل</a></p>', 413));
    })->create();

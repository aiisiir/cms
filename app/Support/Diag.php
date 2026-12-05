<?php

namespace App\Support;

use App\Models\ErrorLog;
use Illuminate\Support\Facades\{Auth, Log};
use Throwable;

/**
 * Server diagnostics: every reported error gets a short reference code (E-7KQ4M2XA), is stored in
 * `error_logs` with its trace and request facts, and the code is the ONLY thing a visitor sees.
 * The super admin pastes the code into the panel's error log to read the details.
 *
 * Used by: bootstrap/app.php (all unhandled errors), App\Rendering\ModuleRenderer (a broken view).
 * Never throws: when the database itself is down the error still reaches the file log, with the code.
 * shortcut: the table is never pruned; add a scheduled prune in M7 (security / maintenance).
 */
final class Diag
{
    /** No 0/O/1/I/L: the code is read aloud and typed by people. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** @param  array<string, mixed>  $context  what the caller knows (module_id, page_id, ...) */
    public static function report(Throwable $e, array $context = []): string
    {
        $code = 'E-'.implode('', array_map(fn () => self::ALPHABET[random_int(0, 30)], range(1, 8)));
        request()->attributes->set('diag_code', $code);

        try {
            $request = app()->runningInConsole() ? null : request();
            ErrorLog::create([
                'code' => $code,
                'created_at' => now(), // app clock (UTC), not the database server's local time
                'class' => $e::class,
                // A QueryException's own message repeats the bound values; the driver message does not.
                'message' => mb_substr($e instanceof \Illuminate\Database\QueryException ? ($e->getPrevious()?->getMessage() ?? $e->getMessage()) : $e->getMessage(), 0, 2000),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 20000),
                'method' => $request?->method(),
                'path' => $request ? mb_substr($request->getPathInfo(), 0, 2048) : null, // never the query string
                'user_id' => Auth::id(),
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'context' => $context ?: null,
            ]);
        } catch (Throwable $storeFailure) {
            Log::critical("[{$code}] could not store the error: ".$storeFailure->getMessage());
        }
        Log::error("[{$code}] ".$e::class.': '.$e->getMessage(), ['exception' => $e] + $context);

        return $code;
    }
}

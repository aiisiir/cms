<?php

namespace App\Http\Middleware;

use App\Support\CspNonce;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security response headers for every response (registered globally in bootstrap/app.php so even
 * 404s carry them). The CSP allows inline code ONLY with the request's nonce; template authors'
 * external scripts also carry the nonce (see Blade site.document). Styles, images and fonts may come
 * from any https host so a designer can use a font/CDN stylesheet without touching code.
 * M7 (Security Center) turns these values into managed settings.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // A new nonce for every request, shared with the page renderer through the container (also correct on long-running servers).
        app()->instance(CspNonce::class, $nonce = new CspNonce);

        $response = $next($request);
        $n = $nonce->value;

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            implode(' ', ["script-src 'self' 'nonce-{$n}'", ...array_map(fn ($h) => 'https://'.$h, $nonce->scriptHosts)]),
            ...($nonce->inlineEvents ? ["script-src-attr 'unsafe-inline'"] : []),
            "style-src 'self' 'nonce-{$n}' https:",
            ...($nonce->styleAttributes ? ["style-src-attr 'unsafe-inline'"] : []),
            "img-src 'self' data: https:",
            "media-src 'self'",
            "font-src 'self' data: https:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $request->isSecure() && $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }
}

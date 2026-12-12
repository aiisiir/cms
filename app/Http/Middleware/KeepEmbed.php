<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\{RedirectResponse, Request};
use Symfony\Component\HttpFoundation\Response;

/**
 * A panel screen opened inside a popup (?embed=1) stays in embed mode after saving: the redirect keeps the flag.
 * The layout hides the menu and top bar for it (admin/layout.blade.php).
 */
class KeepEmbed
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->boolean('embed') && $response instanceof RedirectResponse) {
            $url = $response->getTargetUrl();
            $response->setTargetUrl($url.(str_contains($url, '?') ? '&' : '?').'embed=1');
        }

        return $response;
    }
}

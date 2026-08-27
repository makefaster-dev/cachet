<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Give the public status pages a short freshness window so repeat visits can
 * reuse the cached document instead of re-fetching it. The window is short
 * enough that incident updates still surface quickly, and the directive is
 * private because the response carries session cookies.
 */
class CacheStatusPageResponse
{
    private const MAX_AGE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() || ! $response->isSuccessful()) {
            return $response;
        }

        $routeName = (string) $request->route()?->getName();

        if (! str_starts_with($routeName, 'cachet.status-page')) {
            return $response;
        }

        $response->headers->set(
            'Cache-Control',
            sprintf('private, max-age=%d, stale-while-revalidate=%d', self::MAX_AGE_SECONDS, self::MAX_AGE_SECONDS * 5)
        );

        return $response;
    }
}

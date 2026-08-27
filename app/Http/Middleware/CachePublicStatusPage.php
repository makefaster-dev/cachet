<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve the rendered public status page from a short-lived server-side cache
 * so anonymous visitors get the document without paying the render cost on
 * every request. The cached copy is stored at maximum gzip compression and
 * only used for cookieless requests, so personalized responses (sessions,
 * flash messages) always bypass it.
 */
class CachePublicStatusPage
{
    private const TTL_SECONDS = 30;

    private const CACHEABLE_PREFIXES = ['/incidents/', '/schedules/'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isCacheable($request)) {
            return $next($request);
        }

        $key = 'status-page:'.sha1($request->getPathInfo());
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $this->respond($request, $cached);
        }

        $response = $next($request);

        if ($response->isSuccessful() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $entry = $this->entryFor($response);

            if ($entry !== null) {
                Cache::put($key, $entry, self::TTL_SECONDS);
            }
        }

        return $response;
    }

    private function isCacheable(Request $request): bool
    {
        if (! $request->isMethod('GET') || count($request->cookies) > 0) {
            return false;
        }

        $path = $request->getPathInfo();

        if ($path === '/') {
            return true;
        }

        foreach (self::CACHEABLE_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the cache entry: the body stored gzipped at maximum compression,
     * plus the headers a shared copy may carry (never Set-Cookie).
     */
    private function entryFor(Response $response): ?array
    {
        $content = $response->getContent();

        if ($content === false || $content === '') {
            return null;
        }

        if ($response->headers->get('Content-Encoding') === 'gzip') {
            $content = gzdecode($content);

            if ($content === false) {
                return null;
            }
        } elseif ($response->headers->has('Content-Encoding')) {
            return null;
        }

        $compressed = gzencode($content, 9);

        if ($compressed === false) {
            return null;
        }

        return [
            'body' => base64_encode($compressed),
            'type' => (string) $response->headers->get('Content-Type', 'text/html; charset=utf-8'),
            'cacheControl' => (string) $response->headers->get('Cache-Control', ''),
        ];
    }

    private function respond(Request $request, array $entry): Response
    {
        $body = base64_decode($entry['body']);
        $headers = [
            'Content-Type' => $entry['type'],
            'Vary' => 'Accept-Encoding',
        ];

        if ($entry['cacheControl'] !== '') {
            $headers['Cache-Control'] = $entry['cacheControl'];
        }

        if (str_contains($request->headers->get('Accept-Encoding', ''), 'gzip')) {
            $headers['Content-Encoding'] = 'gzip';

            return response($body, 200, $headers);
        }

        $plain = gzdecode($body);

        return response($plain === false ? '' : $plain, 200, $headers);
    }
}

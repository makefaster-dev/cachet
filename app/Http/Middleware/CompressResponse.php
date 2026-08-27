<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gzip-compress compressible text responses when the client supports it and
 * no upstream server has already applied a content encoding. Status pages are
 * frequently deployed behind minimal web servers with no compression
 * configured, and the uncompressed HTML document then gates first paint.
 */
class CompressResponse
{
    private const MIN_BYTES = 1024;

    private const COMPRESSIBLE_TYPES = [
        'text/html',
        'text/plain',
        'text/css',
        'text/xml',
        'text/javascript',
        'application/javascript',
        'application/json',
        'application/xml',
        'application/rss+xml',
        'application/atom+xml',
        'image/svg+xml',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldCompress($request, $response)) {
            return $response;
        }

        $content = $response->getContent();

        if ($content === false || strlen($content) < self::MIN_BYTES) {
            return $response;
        }

        $compressed = gzencode($content, 6);

        if ($compressed === false || strlen($compressed) >= strlen($content)) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));
        $this->addVaryHeader($response);

        return $response;
    }

    private function shouldCompress(Request $request, Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        if (! str_contains($request->headers->get('Accept-Encoding', ''), 'gzip')) {
            return false;
        }

        if ($response->headers->has('Content-Encoding')) {
            return false;
        }

        if (! $response->isSuccessful()) {
            return false;
        }

        $contentType = strtolower(strtok((string) $response->headers->get('Content-Type'), ';'));

        return in_array($contentType, self::COMPRESSIBLE_TYPES, true);
    }

    private function addVaryHeader(Response $response): void
    {
        $vary = $response->headers->get('Vary', '');

        if (! str_contains(strtolower($vary), 'accept-encoding')) {
            $response->headers->set('Vary', trim($vary === '' ? 'Accept-Encoding' : $vary.', Accept-Encoding'));
        }
    }
}

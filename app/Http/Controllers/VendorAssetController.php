<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve Cachet's prebuilt frontend assets from the vendor package instead of
 * relying on a copy published into public/. Serving them through the app lets
 * it hand pre-gzipped bytes to clients even when the deployment's web server
 * has no compression configured. Compressed siblings are generated once per
 * asset and cached on disk, so steady-state requests only stream a file.
 */
class VendorAssetController
{
    private const TYPES = [
        'css' => 'text/css',
        'js' => 'text/javascript',
        'mjs' => 'text/javascript',
        'map' => 'application/json',
        'json' => 'application/json',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'txt' => 'text/plain',
    ];

    private const PRECOMPRESSED_TYPES = ['text/css', 'text/javascript', 'application/json', 'image/svg+xml', 'text/plain'];

    public function __invoke(Request $request, string $path): Response
    {
        $root = realpath(base_path('vendor/cachethq/core/public'));
        $file = realpath($root.DIRECTORY_SEPARATOR.$path);

        if ($root === false || $file === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $contentType = self::TYPES[$extension] ?? null;

        if ($contentType === null) {
            abort(404);
        }

        $headers = ['Content-Type' => $contentType];

        // Vite build output is content-hashed, so it can be cached forever:
        // any change to the source produces a new URL.
        if (str_starts_with($path, 'build/assets/')) {
            $headers['Cache-Control'] = 'public, max-age=31536000, immutable';
        }

        if (in_array($contentType, self::PRECOMPRESSED_TYPES, true)) {
            $headers['Vary'] = 'Accept-Encoding';

            if (str_contains($request->headers->get('Accept-Encoding', ''), 'gzip')) {
                $gzipPath = $this->compressedSibling($file, $path);

                if ($gzipPath !== null) {
                    $headers['Content-Encoding'] = 'gzip';

                    return response()->file($gzipPath, $headers);
                }
            }
        }

        return response()->file($file, $headers);
    }

    /**
     * Return a cached gzip sibling for the asset, generating it on first use.
     */
    private function compressedSibling(string $file, string $path): ?string
    {
        $cacheDir = storage_path('framework/cache/assets');
        $cachePath = $cacheDir.DIRECTORY_SEPARATOR.sha1($path).'.gz';

        if (is_file($cachePath) && filemtime($cachePath) >= filemtime($file)) {
            return $cachePath;
        }

        $content = file_get_contents($file);

        if ($content === false) {
            return null;
        }

        $compressed = gzencode($content, 9);

        if ($compressed === false || strlen($compressed) >= strlen($content)) {
            return null;
        }

        if (! is_dir($cacheDir) && ! @mkdir($cacheDir, 0755, true) && ! is_dir($cacheDir)) {
            return null;
        }

        if (@file_put_contents($cachePath, $compressed, LOCK_EX) === false) {
            return null;
        }

        return $cachePath;
    }
}

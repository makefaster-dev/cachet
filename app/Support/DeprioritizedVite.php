<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Render Cachet's Vite entry points with the module script requested at low
 * fetch priority. The module executes after parsing either way; lowering its
 * fetch priority stops its bytes from competing with the render-blocking
 * stylesheet for bandwidth before first paint.
 */
class DeprioritizedVite
{
    public static function render(array $entrypoints, string $buildDirectory): HtmlString
    {
        $manifest = json_decode(
            (string) file_get_contents(public_path($buildDirectory.'/manifest.json')),
            true
        ) ?? [];

        $html = '';

        foreach ($entrypoints as $entry) {
            $chunk = $manifest[$entry] ?? null;

            if ($chunk === null) {
                continue;
            }

            $url = e(asset($buildDirectory.'/'.$chunk['file']));

            if (str_ends_with($chunk['file'], '.css')) {
                $html .= '<link rel="preload" as="style" href="'.$url.'" />';
                $html .= '<link rel="stylesheet" href="'.$url.'" />';

                continue;
            }

            $html .= '<script type="module" src="'.$url.'" fetchpriority="low"></script>';
        }

        return new HtmlString($html);
    }
}

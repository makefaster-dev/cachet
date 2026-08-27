<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Render Cachet's Vite entry points with the JavaScript module injected after
 * the document has loaded. The status page is fully server-rendered; the
 * bundle only powers optional interactivity (charts, tabs, popovers), so its
 * transfer should not compete with the document and stylesheet that gate the
 * largest contentful paint.
 */
class PostPaintVite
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
                $css = file_get_contents(base_path('vendor/cachethq/core/public/build/'.$chunk['file']));

                if ($css !== false) {
                    $html .= '<style>'.$css.'</style>';
                } else {
                    $html .= '<link rel="preload" as="style" href="'.$url.'" />';
                    $html .= '<link rel="stylesheet" href="'.$url.'" />';
                }

                continue;
            }

            $html .= <<<HTML
                <script>
                    window.addEventListener('load', function () {
                        var script = document.createElement('script');
                        script.type = 'module';
                        script.src = '{$url}';
                        document.head.appendChild(script);
                    });
                </script>
                HTML;
        }

        return new HtmlString($html);
    }
}

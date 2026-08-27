<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Render Cachet's Vite entry points with the stylesheet inlined into the
 * document instead of linked, so first paint does not wait on an extra CSS
 * round trip. The JavaScript entry stays an external module: it is not
 * render-blocking and benefits from being cached separately.
 */
class InlineVite
{
    public static function render(array $entrypoints, string $buildDirectory): HtmlString
    {
        $buildPath = base_path('vendor/cachethq/core/public/build');
        $manifest = json_decode((string) file_get_contents($buildPath.'/manifest.json'), true) ?? [];

        $html = '';

        foreach ($entrypoints as $entry) {
            $chunk = $manifest[$entry] ?? null;

            if ($chunk === null) {
                continue;
            }

            $file = $chunk['file'];

            if (str_ends_with($file, '.css')) {
                $css = file_get_contents($buildPath.'/'.$file);

                if ($css !== false) {
                    $html .= '<style>'.$css.'</style>';

                    continue;
                }

                $html .= '<link rel="stylesheet" href="'.e(asset($buildDirectory.'/'.$file)).'" />';

                continue;
            }

            $url = e(asset($buildDirectory.'/'.$file));
            $html .= '<link rel="modulepreload" as="script" href="'.$url.'" />';
            $html .= '<script type="module" src="'.$url.'"></script>';
        }

        return new HtmlString($html);
    }
}

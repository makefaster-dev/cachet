<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Copy only Cachet's Vite manifest into public/. The manifest is read
 * server-side by the @vite directive, while the assets themselves are served
 * through the application (see VendorAssetController) so they can be
 * compressed even when the web server has no compression configured.
 */
class PublishViteManifest extends Command
{
    protected $signature = 'cachet:publish-vite-manifest';

    protected $description = "Publish Cachet's Vite manifest without publishing the assets";

    public function handle(): int
    {
        $source = base_path('vendor/cachethq/core/public/build/manifest.json');
        $target = public_path('vendor/cachethq/cachet/build/manifest.json');

        if (! is_file($source)) {
            $this->error("Vite manifest not found at {$source}.");

            return self::FAILURE;
        }

        $dir = dirname($target);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $this->error("Could not create {$dir}.");

            return self::FAILURE;
        }

        copy($source, $target);
        $this->info("Published Vite manifest to {$target}.");

        return self::SUCCESS;
    }
}

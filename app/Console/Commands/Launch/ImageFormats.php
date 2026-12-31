<?php

declare(strict_types=1);

namespace App\Console\Commands\Launch;

/**
 * Whether this PHP's GD can read and write an image format. GD can be enabled and still be
 * built without WebP or AVIF. A class of its own so the launch check can be tested.
 */
class ImageFormats
{
    /** @param 'webp'|'avif' $format */
    public function supported(string $format): bool
    {
        $flag = ['webp' => 'WebP Support', 'avif' => 'AVIF Support'][$format];

        return function_exists('gd_info') && (gd_info()[$flag] ?? false) === true;
    }
}

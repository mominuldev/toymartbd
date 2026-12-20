<?php

declare(strict_types=1);

namespace App\Console\Commands\Launch;

use Composer\InstalledVersions;

/** Which Composer packages this install has (resolved from the container so a test can stand in). */
class InstalledPackages
{
    public function isInstalled(string $package): bool
    {
        return InstalledVersions::isInstalled($package);
    }
}

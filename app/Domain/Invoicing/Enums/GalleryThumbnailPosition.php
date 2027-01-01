<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Enums;

/**
 * Where the product page's gallery thumbnails sit on desktop (Store settings › Site & branding;
 * owner request 2027-01-01). Phones always show them under the photo, so this has no effect there.
 */
enum GalleryThumbnailPosition: string
{
    /** A column to the left of the main photo. */
    case Left = 'left';
    /** A row under the main photo. */
    case Bottom = 'bottom';

    public const self DEFAULT = self::Left;
}

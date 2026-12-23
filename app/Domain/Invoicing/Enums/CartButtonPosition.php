<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Enums;

/**
 * Where the storefront's sticky cart button sits on desktop (Store settings › Site & branding;
 * owner request 2026-12-23). Phones keep the cart in the tab bar, so this has no effect there.
 */
enum CartButtonPosition: string
{
    /** A tab on the right edge, half-way down the window. */
    case RightCentre = 'right_center';
    /** A pill at the top right, under the category bar. */
    case TopRight = 'top_right';
    /** A pill at the bottom right. */
    case BottomRight = 'bottom_right';

    public const self DEFAULT = self::RightCentre;
}

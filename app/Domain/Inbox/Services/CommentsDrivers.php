<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\Enums\CommentPlatform;
use Illuminate\Contracts\Container\Container;

/**
 * The comments driver for a post's platform (rule 5). Facebook is the {@see CommentsDriver} binding; Instagram
 * is the {@see self::INSTAGRAM} binding — both set in AppServiceProvider, so a test swaps either one.
 */
final readonly class CommentsDrivers
{
    /** Container key of the Instagram comments driver. */
    public const string INSTAGRAM = 'inbox.comments.instagram';

    public function __construct(private Container $container) {}

    public function for(CommentPlatform $platform): CommentsDriver
    {
        /** @var CommentsDriver $driver */
        $driver = $this->container->make($platform === CommentPlatform::Instagram ? self::INSTAGRAM : CommentsDriver::class);

        return $driver;
    }
}

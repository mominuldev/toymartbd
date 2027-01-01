<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Exceptions;

use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use DomainException;

/**
 * The draft was changed since the caller read it (its `lock_version` is stale). Rendered by
 * ProblemDetails as a 409 `draft-conflict` whose `draft` member is the current draft.
 */
final class DraftConflict extends DomainException
{
    public function __construct(public readonly LayoutKey $placement)
    {
        parent::__construct((string) __('cms_draft.conflict'));
    }
}

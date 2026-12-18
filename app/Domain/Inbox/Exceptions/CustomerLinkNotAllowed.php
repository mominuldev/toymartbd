<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Only a Messenger or Instagram chat is linked by hand; WhatsApp and live chat link by phone. → 409 `conflict`. */
final class CustomerLinkNotAllowed extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('Only a Messenger or Instagram chat can be linked to a customer by hand.');
    }
}

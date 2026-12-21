<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Exceptions;

use RuntimeException;

/**
 * The send request may have reached the provider, but no answer came back (a read timeout, a
 * connection dropped after the request was written). The provider may well have accepted it, so
 * the send job must NOT retry: it settles the message as `failed` with code `unconfirmed` and
 * staff check the customer's chat before sending again (audit FU-X3). The message never carries
 * the URL, the token or the recipient.
 */
final class SendUnconfirmed extends RuntimeException {}

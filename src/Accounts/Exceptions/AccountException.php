<?php

declare(strict_types=1);

namespace Fam\Accounts\Exceptions;

use Exception;
use GraphQL\Error\ClientAware;

/**
 * Raised when an account cannot be stored or shared. Safe to show to the client.
 */
class AccountException extends Exception implements ClientAware
{
    public static function alreadySharedWithFamily(): self
    {
        return new self('This account is already shared with the family.');
    }

    public function isClientSafe(): bool
    {
        return true;
    }
}

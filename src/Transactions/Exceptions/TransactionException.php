<?php

declare(strict_types=1);

namespace Fam\Transactions\Exceptions;

use Exception;
use GraphQL\Error\ClientAware;

/**
 * Raised when a transaction cannot be stored. Safe to show to the client.
 */
class TransactionException extends Exception implements ClientAware
{
    public static function zeroAmount(): self
    {
        return new self('A transaction amount cannot be zero.');
    }

    public static function splitsExceedAmount(): self
    {
        return new self('The splits cannot add up to more than the transaction amount.');
    }

    public static function duplicateSplitMember(): self
    {
        return new self('A family member can only have one split per transaction.');
    }

    public static function amountBelowSplits(): self
    {
        return new self('The transaction amount cannot be lower than what is already split among family members.');
    }

    public function isClientSafe(): bool
    {
        return true;
    }
}

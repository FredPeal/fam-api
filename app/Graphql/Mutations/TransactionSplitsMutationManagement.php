<?php

declare(strict_types=1);

namespace App\Graphql\Mutations;

use App\Models\User;
use Fam\Families\Models\FamilyMember;
use Fam\Transactions\Actions\SetTransactionSplits;
use Fam\Transactions\DataTransferObject\TransactionSplit as TransactionSplitDto;
use Fam\Transactions\Models\Transaction;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Builder;

final class TransactionSplitsMutationManagement
{
    /**
     * Replace the splits of a transaction owned by the authenticated user. Every member must belong
     * to a family the user owns or is a member of, otherwise it is reported as not found.
     *
     * @param  array{id: int|string, splits: array<int, array{family_member_id: int|string, amount: float}>}  $args
     */
    public function set(mixed $root, array $args): Transaction
    {
        /** @var User $user */
        $user = auth()->user();

        $transaction = Transaction::query()
            ->ownedBy($user)
            ->findOr($args['id'], fn () => throw new Error('Transaction not found.'));

        $splitDtos = array_map(
            fn (array $split): TransactionSplitDto => new TransactionSplitDto(
                familyMember: FamilyMember::query()
                    ->whereHas('family', fn (Builder $family) => $family->accessibleBy($user))
                    ->findOr($split['family_member_id'], fn () => throw new Error('Family member not found.')),
                amount: (float) $split['amount'],
            ),
            $args['splits'],
        );

        return (new SetTransactionSplits($transaction, $splitDtos))->execute($args);
    }
}

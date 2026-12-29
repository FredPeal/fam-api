<?php

declare(strict_types=1);

namespace App\Graphql\Mutations;

use App\Models\User;
use Fam\Accounts\Actions\CreateFamilyAccount;
use Fam\Accounts\Actions\DeleteFamilyAccount;
use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Families\Models\Family;
use GraphQL\Error\Error;

final class FamilyAccountsMutationManagement
{
    /**
     * Share an account owned by the authenticated user with a family they own or belong to.
     *
     * @param  array{family_id: int|string, account_id: int|string}  $args
     */
    public function create(mixed $root, array $args): FamilyAccount
    {
        /** @var User $user */
        $user = auth()->user();

        $family = Family::query()
            ->accessibleBy($user)
            ->findOr($args['family_id'], fn () => throw new Error('Family not found.'));

        $account = Account::query()
            ->ownedBy($user)
            ->findOr($args['account_id'], fn () => throw new Error('Account not found.'));

        return (new CreateFamilyAccount($family, $account))->execute($args);
    }

    /**
     * Stop sharing an account. Allowed to the family owner and to the account owner.
     *
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args): bool
    {
        /** @var User $user */
        $user = auth()->user();

        $familyAccount = FamilyAccount::query()
            ->manageableBy($user)
            ->findOr($args['id'], fn () => throw new Error('Family account not found.'));

        return (new DeleteFamilyAccount($familyAccount))->execute($args);
    }
}

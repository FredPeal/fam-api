<?php

declare(strict_types=1);

namespace App\Graphql\Queries;

use App\Models\User;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Families\Models\Family;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Collection;

final class FamilyAccountsQueries
{
    /**
     * List the accounts shared with a family the authenticated user owns or belongs to.
     *
     * @param  array{family_id: int|string}  $args
     * @return Collection<int, FamilyAccount>
     */
    public function familyAccounts(mixed $root, array $args): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        $family = Family::query()
            ->accessibleBy($user)
            ->findOr($args['family_id'], fn () => throw new Error('Family not found.'));

        return FamilyAccount::query()
            ->where('family_id', $family->id)
            ->with('account')
            ->get()
            ->sortBy(fn (FamilyAccount $familyAccount): string => $familyAccount->account->name)
            ->values();
    }
}

<?php

declare(strict_types=1);

namespace App\Graphql\Queries;

use App\Models\User;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Collection;

final class FamilyMembersQueries
{
    /**
     * List the members of a family the authenticated user owns or belongs to.
     *
     * @param  array{family_id: int|string}  $args
     * @return Collection<int, FamilyMember>
     */
    public function familyMembers(mixed $root, array $args): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        $family = Family::query()
            ->accessibleBy($user)
            ->findOr($args['family_id'], fn () => throw new Error('Family not found.'));

        return FamilyMember::query()
            ->where('family_id', $family->id)
            ->with('user')
            ->get()
            ->sortBy(fn (FamilyMember $familyMember): string => $familyMember->user->name)
            ->values();
    }
}

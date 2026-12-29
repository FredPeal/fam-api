<?php

declare(strict_types=1);

namespace App\Graphql\Mutations;

use App\Models\User;
use Fam\Families\Actions\DeleteFamilyMember;
use Fam\Families\Actions\UpdateFamilyMember;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Models\FamilyMember;
use GraphQL\Error\Error;

final class FamilyMembersMutationManagement
{
    /**
     * Change the role of a member. Allowed to the family owner and to its admins.
     *
     * @param  array{id: int|string, member_type: string}  $args
     */
    public function update(mixed $root, array $args): FamilyMember
    {
        /** @var User $user */
        $user = auth()->user();
        $familyMember = $this->findFamilyMember($args['id']);

        if (! $familyMember->family->isManagedBy($user)) {
            throw new Error('Family member not found.');
        }

        return (new UpdateFamilyMember($familyMember, MemberTypeName::from($args['member_type'])))->execute($args);
    }

    /**
     * Remove a member. Allowed to the family owner, to its admins and to the member leaving.
     *
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args): bool
    {
        /** @var User $user */
        $user = auth()->user();
        $familyMember = $this->findFamilyMember($args['id']);

        if ($familyMember->user_id !== $user->id && ! $familyMember->family->isManagedBy($user)) {
            throw new Error('Family member not found.');
        }

        return (new DeleteFamilyMember($familyMember))->execute($args);
    }

    private function findFamilyMember(int|string $id): FamilyMember
    {
        return FamilyMember::query()
            ->with('family')
            ->findOr($id, fn () => throw new Error('Family member not found.'));
    }
}

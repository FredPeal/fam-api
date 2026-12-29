<?php

declare(strict_types=1);

namespace Fam\Families\Actions;

use Fam\Accounts\Models\FamilyAccount;
use Fam\Categories\Models\FamilyCategory;
use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Families\Models\FamilyMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Override;

class DeleteFamilyMember implements ActionInterface
{
    public function __construct(public FamilyMember $familyMember) {}

    /**
     * Remove the member from the family. The accounts and categories the member shared with
     * the family stop being shared, so the family no longer sees them.
     */
    #[Override]
    public function execute(array $params): bool
    {
        return DB::transaction(function (): bool {
            $userId = $this->familyMember->user_id;
            $familyId = $this->familyMember->family_id;

            FamilyAccount::query()
                ->where('family_id', $familyId)
                ->whereHas('account', fn (Builder $account) => $account->where('user_id', $userId))
                ->delete();

            FamilyCategory::query()
                ->where('families_id', $familyId)
                ->whereHas('category', fn (Builder $category) => $category->where('user_id', $userId))
                ->delete();

            return (bool) $this->familyMember->delete();
        });
    }
}

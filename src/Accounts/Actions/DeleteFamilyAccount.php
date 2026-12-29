<?php

declare(strict_types=1);

namespace Fam\Accounts\Actions;

use Fam\Accounts\Models\FamilyAccount;
use Fam\Contracts\Interfaces\ActionInterface;
use Override;

class DeleteFamilyAccount implements ActionInterface
{
    public function __construct(public FamilyAccount $familyAccount) {}

    /**
     * Stop sharing the account with the family. The account itself is kept.
     */
    #[Override]
    public function execute(array $params): bool
    {
        return (bool) $this->familyAccount->delete();
    }
}

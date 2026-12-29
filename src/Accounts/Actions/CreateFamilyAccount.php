<?php

declare(strict_types=1);

namespace Fam\Accounts\Actions;

use Fam\Accounts\Exceptions\AccountException;
use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Families\Models\Family;
use Override;

class CreateFamilyAccount implements ActionInterface
{
    public function __construct(
        public Family $family,
        public Account $account,
    ) {}

    /**
     * Share the account with the family. An account can be shared with a family only once.
     */
    #[Override]
    public function execute(array $params): FamilyAccount
    {
        $alreadyShared = FamilyAccount::query()
            ->where('family_id', $this->family->id)
            ->where('account_id', $this->account->id)
            ->exists();

        if ($alreadyShared) {
            throw AccountException::alreadySharedWithFamily();
        }

        return FamilyAccount::create([
            'family_id' => $this->family->id,
            'account_id' => $this->account->id,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Fam\Families\Actions;

use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Models\FamilyMember;
use Fam\Families\Models\MemberType;
use Override;

class UpdateFamilyMember implements ActionInterface
{
    public function __construct(
        public FamilyMember $familyMember,
        public MemberTypeName $memberTypeName,
    ) {}

    /**
     * Change the role the member has in the family.
     */
    #[Override]
    public function execute(array $params): FamilyMember
    {
        $this->familyMember->update([
            'member_type_id' => MemberType::named($this->memberTypeName)->id,
        ]);

        return $this->familyMember;
    }
}

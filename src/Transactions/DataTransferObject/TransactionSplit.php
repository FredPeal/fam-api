<?php

declare(strict_types=1);

namespace Fam\Transactions\DataTransferObject;

use Fam\Families\Models\FamilyMember;
use Spatie\LaravelData\Data;

class TransactionSplit extends Data
{
    public function __construct(
        public FamilyMember $familyMember,
        public float $amount,
    ) {}
}

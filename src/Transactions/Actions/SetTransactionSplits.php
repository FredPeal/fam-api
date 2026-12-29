<?php

declare(strict_types=1);

namespace Fam\Transactions\Actions;

use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Transactions\DataTransferObject\TransactionSplit as TransactionSplitDto;
use Fam\Transactions\Exceptions\TransactionException;
use Fam\Transactions\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Override;

class SetTransactionSplits implements ActionInterface
{
    /**
     * @param  array<int, TransactionSplitDto>  $splitDtos
     */
    public function __construct(
        public Transaction $transaction,
        public array $splitDtos,
    ) {}

    /**
     * Replace the splits of the transaction with the given ones: members left out lose their split
     * and an empty list clears them all. A member can appear only once and the splits cannot add up to more than the transaction amount;
     * whatever is not assigned stays with the owner of the transaction.
     */
    #[Override]
    public function execute(array $params): Transaction
    {
        $familyMemberIds = array_map(
            fn (TransactionSplitDto $splitDto): int => $splitDto->familyMember->id,
            $this->splitDtos,
        );

        if (count($familyMemberIds) !== count(array_unique($familyMemberIds))) {
            throw TransactionException::duplicateSplitMember();
        }

        $total = round(array_sum(array_map(
            fn (TransactionSplitDto $splitDto): float => round($splitDto->amount, 2),
            $this->splitDtos,
        )), 2);

        if ($total > round((float) $this->transaction->amount, 2)) {
            throw TransactionException::splitsExceedAmount();
        }

        return DB::transaction(function () use ($familyMemberIds): Transaction {
            $this->transaction->splits()->whereNotIn('family_member_id', $familyMemberIds)->delete();

            foreach ($this->splitDtos as $splitDto) {
                $this->transaction->splits()->updateOrCreate(
                    ['family_member_id' => $splitDto->familyMember->id],
                    ['amount' => round($splitDto->amount, 2)],
                );
            }

            return $this->transaction->unsetRelation('splits');
        });
    }
}

<?php

namespace Database\Factories;

use Fam\Families\Models\FamilyMember;
use Fam\Transactions\Models\Transaction;
use Fam\Transactions\Models\TransactionSplit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionSplit>
 */
class TransactionSplitFactory extends Factory
{
    protected $model = TransactionSplit::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transaction_id' => Transaction::factory(),
            'family_member_id' => FamilyMember::factory(),
            'amount' => fake()->randomFloat(2, 1, 100),
        ];
    }
}

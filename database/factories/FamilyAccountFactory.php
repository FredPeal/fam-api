<?php

namespace Database\Factories;

use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Families\Models\Family;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FamilyAccount>
 */
class FamilyAccountFactory extends Factory
{
    protected $model = FamilyAccount::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'family_id' => Family::factory(),
            'account_id' => Account::factory(),
        ];
    }
}

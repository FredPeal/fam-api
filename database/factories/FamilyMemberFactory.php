<?php

namespace Database\Factories;

use App\Models\User;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Fam\Families\Models\MemberType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FamilyMember>
 */
class FamilyMemberFactory extends Factory
{
    protected $model = FamilyMember::class;

    /**
     * Define the model's default state: a regular member.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'family_id' => Family::factory(),
            'member_type_id' => fn (): int => MemberType::named(MemberTypeName::Member)->id,
            'invited_by' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'member_type_id' => MemberType::named(MemberTypeName::Admin)->id,
        ]);
    }
}

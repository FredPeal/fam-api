<?php

namespace Tests\Feature\Graphql\Queries;

use App\Models\User;
use Database\Seeders\MemberTypeSeeder;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class FamilyMembersQueriesTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_unauthenticated_error(): void
    {
        $response = $this->graphQL(/** @lang GraphQL */ '
            { familyMembers(family_id: 1) { id } }
        ');

        $response->assertGraphQLErrorMessage('Unauthenticated.');
    }

    public function test_family_members_returns_the_members_of_the_owned_family_sorted_by_name_with_their_role_and_inviter(): void
    {
        $owner = User::factory()->create(['name' => 'Olivia']);
        $family = Family::factory()->for($owner)->create();
        FamilyMember::factory()
            ->for($family)
            ->for(User::factory()->state(['name' => 'Zoe']))
            ->create(['invited_by' => $owner->id]);
        FamilyMember::factory()
            ->for($family)
            ->for(User::factory()->state(['name' => 'Adam']))
            ->admin()
            ->create();
        FamilyMember::factory()->create();
        Sanctum::actingAs($owner);

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) {
                familyMembers(family_id: $familyId) { user { name } memberType { name } invitedBy { name } }
            }
        ', ['familyId' => $family->id]);

        $response->assertGraphQLErrorFree();
        $this->assertSame([
            ['user' => ['name' => 'Adam'], 'memberType' => ['name' => 'admin'], 'invitedBy' => null],
            ['user' => ['name' => 'Zoe'], 'memberType' => ['name' => 'member'], 'invitedBy' => ['name' => 'Olivia']],
        ], $response->json('data.familyMembers'));
    }

    public function test_family_members_is_visible_to_a_member_of_the_family(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($member)->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) { familyMembers(family_id: $familyId) { user { id } } }
        ', ['familyId' => $family->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.familyMembers', [['user' => ['id' => (string) $member->id]]]);
    }

    public function test_family_members_of_a_family_the_user_does_not_belong_to_returns_not_found_error(): void
    {
        $otherFamily = Family::factory()->create();
        FamilyMember::factory()->for($otherFamily)->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) { familyMembers(family_id: $familyId) { id } }
        ', ['familyId' => $otherFamily->id]);

        $response->assertGraphQLErrorMessage('Family not found.');
    }

    public function test_member_types_returns_the_seeded_types_with_their_description(): void
    {
        $this->seed(MemberTypeSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            { memberTypes { name description } }
        ');

        $response->assertGraphQLErrorFree();
        $this->assertSame(
            array_map(fn (MemberTypeName $type): array => ['name' => $type->value, 'description' => $type->description()], MemberTypeName::cases()),
            $response->json('data.memberTypes'),
        );
    }
}

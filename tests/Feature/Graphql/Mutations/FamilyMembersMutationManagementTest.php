<?php

namespace Tests\Feature\Graphql\Mutations;

use App\Models\User;
use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Categories\Models\Category;
use Fam\Categories\Models\FamilyCategory;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Fam\Families\Models\MemberType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class FamilyMembersMutationManagementTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    private const string PROMOTE_TO_ADMIN = /** @lang GraphQL */ '
        mutation ($id: ID!) {
            updateFamilyMember(id: $id, member_type: ADMIN) { memberType { name } }
        }
    ';

    private const string DELETE_FAMILY_MEMBER = /** @lang GraphQL */ '
        mutation ($id: ID!) { deleteFamilyMember(id: $id) }
    ';

    public function test_unauthenticated_request_returns_unauthenticated_error_and_changes_nothing(): void
    {
        $familyMember = FamilyMember::factory()->create();

        $response = $this->graphQL(self::DELETE_FAMILY_MEMBER, ['id' => $familyMember->id]);

        $response->assertGraphQLErrorMessage('Unauthenticated.');
        $this->assertModelExists($familyMember);
    }

    public function test_update_family_member_lets_the_family_owner_change_the_role(): void
    {
        $owner = User::factory()->create();
        $familyMember = FamilyMember::factory()->for(Family::factory()->for($owner))->create();
        Sanctum::actingAs($owner);

        $response = $this->graphQL(self::PROMOTE_TO_ADMIN, ['id' => $familyMember->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.updateFamilyMember.memberType.name', 'admin');
        $this->assertDatabaseHas('family_members', [
            'id' => $familyMember->id,
            'member_type_id' => MemberType::named(MemberTypeName::Admin)->id,
        ]);
    }

    public function test_update_family_member_lets_an_admin_of_the_family_change_the_role(): void
    {
        $admin = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($admin)->admin()->create();
        $familyMember = FamilyMember::factory()->for($family)->admin()->create();
        Sanctum::actingAs($admin);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) {
                updateFamilyMember(id: $id, member_type: MEMBER) { memberType { name } }
            }
        ', ['id' => $familyMember->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.updateFamilyMember.memberType.name', 'member');
    }

    public function test_update_family_member_by_a_regular_member_returns_not_found_error_and_changes_nothing(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        $membership = FamilyMember::factory()->for($family)->for($member)->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(self::PROMOTE_TO_ADMIN, ['id' => $membership->id]);

        $response->assertGraphQLErrorMessage('Family member not found.');
        $this->assertDatabaseHas('family_members', [
            'id' => $membership->id,
            'member_type_id' => MemberType::named(MemberTypeName::Member)->id,
        ]);
    }

    public function test_update_family_member_by_an_admin_of_another_family_returns_not_found_error_and_changes_nothing(): void
    {
        $outsider = User::factory()->create();
        FamilyMember::factory()->for($outsider)->admin()->create();
        $familyMember = FamilyMember::factory()->create();
        Sanctum::actingAs($outsider);

        $response = $this->graphQL(self::PROMOTE_TO_ADMIN, ['id' => $familyMember->id]);

        $response->assertGraphQLErrorMessage('Family member not found.');
        $this->assertDatabaseHas('family_members', [
            'id' => $familyMember->id,
            'member_type_id' => MemberType::named(MemberTypeName::Member)->id,
        ]);
    }

    public function test_update_family_member_to_owner_is_rejected_by_the_schema(): void
    {
        $owner = User::factory()->create();
        $familyMember = FamilyMember::factory()->for(Family::factory()->for($owner))->create();
        Sanctum::actingAs($owner);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) {
                updateFamilyMember(id: $id, member_type: OWNER) { id }
            }
        ', ['id' => $familyMember->id]);

        $this->assertStringContainsString('OWNER', (string) $response->json('errors.0.message'));
        $this->assertDatabaseHas('family_members', [
            'id' => $familyMember->id,
            'member_type_id' => MemberType::named(MemberTypeName::Member)->id,
        ]);
    }

    public function test_delete_family_member_by_the_owner_removes_the_member_and_stops_sharing_only_what_the_member_shared(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $family = Family::factory()->for($owner)->create();
        $familyMember = FamilyMember::factory()->for($family)->for($member)->create();
        $memberAccountLink = FamilyAccount::factory()
            ->for($family, 'family')
            ->for(Account::factory()->for($member), 'account')
            ->create();
        $memberCategoryLink = FamilyCategory::factory()
            ->for($family, 'family')
            ->for(Category::factory()->for($member), 'category')
            ->create();
        $ownerAccountLink = FamilyAccount::factory()
            ->for($family, 'family')
            ->for(Account::factory()->for($owner), 'account')
            ->create();
        $memberAccountLinkElsewhere = FamilyAccount::factory()
            ->for(Account::factory()->for($member), 'account')
            ->create();
        Sanctum::actingAs($owner);

        $response = $this->graphQL(self::DELETE_FAMILY_MEMBER, ['id' => $familyMember->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.deleteFamilyMember', true);
        $this->assertModelMissing($familyMember);
        $this->assertModelMissing($memberAccountLink);
        $this->assertSoftDeleted($memberCategoryLink);
        $this->assertModelExists($ownerAccountLink);
        $this->assertModelExists($memberAccountLinkElsewhere);
        $this->assertDatabaseHas('accounts', ['id' => $memberAccountLink->account_id]);
    }

    public function test_delete_family_member_lets_an_admin_remove_another_member(): void
    {
        $admin = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($admin)->admin()->create();
        $familyMember = FamilyMember::factory()->for($family)->create();
        Sanctum::actingAs($admin);

        $response = $this->graphQL(self::DELETE_FAMILY_MEMBER, ['id' => $familyMember->id]);

        $response->assertGraphQLErrorFree();
        $this->assertModelMissing($familyMember);
    }

    public function test_delete_family_member_lets_a_member_leave_the_family(): void
    {
        $member = User::factory()->create();
        $membership = FamilyMember::factory()->for($member)->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(self::DELETE_FAMILY_MEMBER, ['id' => $membership->id]);

        $response->assertGraphQLErrorFree();
        $this->assertModelMissing($membership);
    }

    public function test_delete_family_member_by_a_regular_member_removing_someone_else_returns_not_found_error_and_keeps_them(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($member)->create();
        $otherMember = FamilyMember::factory()->for($family)->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(self::DELETE_FAMILY_MEMBER, ['id' => $otherMember->id]);

        $response->assertGraphQLErrorMessage('Family member not found.');
        $this->assertModelExists($otherMember);
    }
}

<?php

namespace Tests\Feature\Graphql\Mutations;

use App\Models\User;
use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class FamilyAccountsMutationManagementTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    private const string CREATE_FAMILY_ACCOUNT = /** @lang GraphQL */ '
        mutation ($familyId: ID!, $accountId: ID!) {
            createFamilyAccount(input: { family_id: $familyId, account_id: $accountId }) {
                family { id } account { id }
            }
        }
    ';

    public function test_unauthenticated_request_returns_unauthenticated_error_and_creates_nothing(): void
    {
        $family = Family::factory()->create();
        $account = Account::factory()->create();

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $family->id, 'accountId' => $account->id]);

        $response->assertGraphQLErrorMessage('Unauthenticated.');
        $this->assertDatabaseCount('account_family', 0);
    }

    public function test_create_family_account_shares_an_owned_account_with_an_owned_family(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $account = Account::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $family->id, 'accountId' => $account->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.createFamilyAccount', [
            'family' => ['id' => (string) $family->id],
            'account' => ['id' => (string) $account->id],
        ]);
        $this->assertDatabaseHas('account_family', ['family_id' => $family->id, 'account_id' => $account->id]);
    }

    public function test_create_family_account_lets_a_member_share_their_account_with_the_family(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($member)->create();
        $account = Account::factory()->for($member)->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $family->id, 'accountId' => $account->id]);

        $response->assertGraphQLErrorFree();
        $this->assertDatabaseHas('account_family', ['family_id' => $family->id, 'account_id' => $account->id]);
    }

    public function test_create_family_account_for_an_already_shared_account_returns_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $account = Account::factory()->for($user)->create();
        FamilyAccount::factory()->for($family, 'family')->for($account, 'account')->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $family->id, 'accountId' => $account->id]);

        $response->assertGraphQLErrorMessage('This account is already shared with the family.');
        $this->assertDatabaseCount('account_family', 1);
    }

    public function test_create_family_account_with_a_family_the_user_does_not_belong_to_returns_not_found_error(): void
    {
        $user = User::factory()->create();
        $otherFamily = Family::factory()->create();
        $account = Account::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $otherFamily->id, 'accountId' => $account->id]);

        $response->assertGraphQLErrorMessage('Family not found.');
        $this->assertDatabaseCount('account_family', 0);
    }

    public function test_create_family_account_with_an_account_owned_by_another_user_returns_not_found_error(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $otherAccount = Account::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::CREATE_FAMILY_ACCOUNT, ['familyId' => $family->id, 'accountId' => $otherAccount->id]);

        $response->assertGraphQLErrorMessage('Account not found.');
        $this->assertDatabaseCount('account_family', 0);
    }

    public function test_delete_family_account_removes_the_link_and_keeps_the_account_when_the_user_owns_the_family(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $familyAccount = FamilyAccount::factory()->for($family, 'family')->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteFamilyAccount(id: $id) }
        ', ['id' => $familyAccount->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.deleteFamilyAccount', true);
        $this->assertModelMissing($familyAccount);
        $this->assertDatabaseHas('accounts', ['id' => $familyAccount->account_id]);
    }

    public function test_delete_family_account_removes_the_link_when_the_user_owns_the_account(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->for($user)->create();
        $familyAccount = FamilyAccount::factory()->for($account, 'account')->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteFamilyAccount(id: $id) }
        ', ['id' => $familyAccount->id]);

        $response->assertGraphQLErrorFree();
        $this->assertModelMissing($familyAccount);
    }

    public function test_delete_family_account_by_a_member_who_owns_neither_returns_not_found_error_and_keeps_it(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($member)->create();
        $familyAccount = FamilyAccount::factory()->for($family, 'family')->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteFamilyAccount(id: $id) }
        ', ['id' => $familyAccount->id]);

        $response->assertGraphQLErrorMessage('Family account not found.');
        $this->assertModelExists($familyAccount);
    }
}

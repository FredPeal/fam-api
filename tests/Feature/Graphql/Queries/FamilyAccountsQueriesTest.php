<?php

namespace Tests\Feature\Graphql\Queries;

use App\Models\User;
use Fam\Accounts\Models\Account;
use Fam\Accounts\Models\FamilyAccount;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class FamilyAccountsQueriesTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_unauthenticated_error(): void
    {
        $response = $this->graphQL(/** @lang GraphQL */ '
            { familyAccounts(family_id: 1) { id } }
        ');

        $response->assertGraphQLErrorMessage('Unauthenticated.');
    }

    public function test_family_accounts_returns_the_links_of_the_owned_family_sorted_by_account_name(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $savings = FamilyAccount::factory()
            ->for($family, 'family')
            ->for(Account::factory()->for($user)->state(['name' => 'Savings']), 'account')
            ->create();
        $cash = FamilyAccount::factory()
            ->for($family, 'family')
            ->for(Account::factory()->for($user)->state(['name' => 'Cash']), 'account')
            ->create();
        FamilyAccount::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) {
                familyAccounts(family_id: $familyId) { id family { id } account { name } }
            }
        ', ['familyId' => $family->id]);

        $response->assertGraphQLErrorFree();
        $this->assertSame([
            ['id' => (string) $cash->id, 'family' => ['id' => (string) $family->id], 'account' => ['name' => 'Cash']],
            ['id' => (string) $savings->id, 'family' => ['id' => (string) $family->id], 'account' => ['name' => 'Savings']],
        ], $response->json('data.familyAccounts'));
    }

    public function test_family_accounts_is_visible_to_a_member_of_the_family(): void
    {
        $member = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($member)->create();
        FamilyAccount::factory()->for($family, 'family')->create();
        Sanctum::actingAs($member);

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) { familyAccounts(family_id: $familyId) { id } }
        ', ['familyId' => $family->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonCount(1, 'data.familyAccounts');
    }

    public function test_family_accounts_of_a_family_the_user_does_not_belong_to_returns_not_found_error(): void
    {
        $otherFamily = Family::factory()->create();
        FamilyAccount::factory()->for($otherFamily, 'family')->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($familyId: ID!) { familyAccounts(family_id: $familyId) { id } }
        ', ['familyId' => $otherFamily->id]);

        $response->assertGraphQLErrorMessage('Family not found.');
    }
}

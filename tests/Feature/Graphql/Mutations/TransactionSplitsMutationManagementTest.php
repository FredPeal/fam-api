<?php

namespace Tests\Feature\Graphql\Mutations;

use App\Models\User;
use Fam\Families\Models\Family;
use Fam\Families\Models\FamilyMember;
use Fam\Transactions\Models\Transaction;
use Fam\Transactions\Models\TransactionSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class TransactionSplitsMutationManagementTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    private const string SET_TRANSACTION_SPLITS = /** @lang GraphQL */ '
        mutation ($id: ID!, $splits: [TransactionSplitInput!]!) {
            setTransactionSplits(id: $id, splits: $splits) {
                splits { amount familyMember { id } }
            }
        }
    ';

    public function test_unauthenticated_request_returns_unauthenticated_error_and_creates_nothing(): void
    {
        $transaction = Transaction::factory()->create(['amount' => 100]);
        $familyMember = FamilyMember::factory()->create();

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [['family_member_id' => $familyMember->id, 'amount' => 10]],
        ]);

        $response->assertGraphQLErrorMessage('Unauthenticated.');
        $this->assertDatabaseCount('transaction_splits', 0);
    }

    public function test_set_transaction_splits_assigns_parts_of_the_transaction_to_members_of_the_owned_family(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $first = FamilyMember::factory()->for($family)->create();
        $second = FamilyMember::factory()->for($family)->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [
                ['family_member_id' => $first->id, 'amount' => 60.5],
                ['family_member_id' => $second->id, 'amount' => 39.5],
            ],
        ]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.setTransactionSplits.splits', [
            ['amount' => 60.5, 'familyMember' => ['id' => (string) $first->id]],
            ['amount' => 39.5, 'familyMember' => ['id' => (string) $second->id]],
        ]);
        $this->assertDatabaseHas('transaction_splits', ['transaction_id' => $transaction->id, 'family_member_id' => $first->id, 'amount' => 60.5]);
        $this->assertDatabaseHas('transaction_splits', ['transaction_id' => $transaction->id, 'family_member_id' => $second->id, 'amount' => 39.5]);
    }

    public function test_set_transaction_splits_lets_a_member_split_with_members_of_a_family_they_belong_to(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->create();
        FamilyMember::factory()->for($family)->for($user)->create();
        $relative = FamilyMember::factory()->for($family)->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [['family_member_id' => $relative->id, 'amount' => 50]],
        ]);

        $response->assertGraphQLErrorFree();
        $this->assertDatabaseHas('transaction_splits', ['transaction_id' => $transaction->id, 'family_member_id' => $relative->id, 'amount' => 50]);
    }

    public function test_set_transaction_splits_replaces_the_previous_splits(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $kept = FamilyMember::factory()->for($family)->create();
        $removed = FamilyMember::factory()->for($family)->create();
        $added = FamilyMember::factory()->for($family)->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        $keptSplit = TransactionSplit::factory()->for($transaction)->for($kept)->create(['amount' => 10]);
        $removedSplit = TransactionSplit::factory()->for($transaction)->for($removed)->create(['amount' => 20]);
        $otherTransactionSplit = TransactionSplit::factory()->for($removed)->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [
                ['family_member_id' => $kept->id, 'amount' => 30],
                ['family_member_id' => $added->id, 'amount' => 40],
            ],
        ]);

        $response->assertGraphQLErrorFree();
        $this->assertDatabaseHas('transaction_splits', ['id' => $keptSplit->id, 'amount' => 30]);
        $this->assertDatabaseHas('transaction_splits', ['transaction_id' => $transaction->id, 'family_member_id' => $added->id, 'amount' => 40]);
        $this->assertModelMissing($removedSplit);
        $this->assertModelExists($otherTransactionSplit);
    }

    public function test_set_transaction_splits_with_an_empty_list_clears_the_splits(): void
    {
        $user = User::factory()->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        $split = TransactionSplit::factory()
            ->for($transaction)
            ->for(FamilyMember::factory()->for(Family::factory()->for($user)))
            ->create(['amount' => 10]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, ['id' => $transaction->id, 'splits' => []]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.setTransactionSplits.splits', []);
        $this->assertModelMissing($split);
    }

    public function test_set_transaction_splits_adding_up_to_more_than_the_amount_returns_error_and_keeps_the_previous_splits(): void
    {
        $user = User::factory()->create();
        $family = Family::factory()->for($user)->create();
        $first = FamilyMember::factory()->for($family)->create();
        $second = FamilyMember::factory()->for($family)->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        $split = TransactionSplit::factory()->for($transaction)->for($first)->create(['amount' => 10]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [
                ['family_member_id' => $first->id, 'amount' => 60],
                ['family_member_id' => $second->id, 'amount' => 40.01],
            ],
        ]);

        $response->assertGraphQLErrorMessage('The splits cannot add up to more than the transaction amount.');
        $this->assertDatabaseCount('transaction_splits', 1);
        $this->assertDatabaseHas('transaction_splits', ['id' => $split->id, 'amount' => 10]);
    }

    public function test_set_transaction_splits_with_a_member_of_a_family_the_user_does_not_belong_to_returns_not_found_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        $stranger = FamilyMember::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [['family_member_id' => $stranger->id, 'amount' => 10]],
        ]);

        $response->assertGraphQLErrorMessage('Family member not found.');
        $this->assertDatabaseCount('transaction_splits', 0);
    }

    public function test_set_transaction_splits_on_a_transaction_owned_by_another_user_returns_not_found_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $familyMember = FamilyMember::factory()->for(Family::factory()->for($user))->create();
        $otherTransaction = Transaction::factory()->create(['amount' => 100]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $otherTransaction->id,
            'splits' => [['family_member_id' => $familyMember->id, 'amount' => 10]],
        ]);

        $response->assertGraphQLErrorMessage('Transaction not found.');
        $this->assertDatabaseCount('transaction_splits', 0);
    }

    public function test_set_transaction_splits_with_the_same_member_twice_returns_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $familyMember = FamilyMember::factory()->for(Family::factory()->for($user))->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [
                ['family_member_id' => $familyMember->id, 'amount' => 10],
                ['family_member_id' => $familyMember->id, 'amount' => 20],
            ],
        ]);

        $response->assertGraphQLErrorMessage('A family member can only have one split per transaction.');
        $this->assertDatabaseCount('transaction_splits', 0);
    }

    public function test_set_transaction_splits_with_a_zero_amount_returns_validation_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $familyMember = FamilyMember::factory()->for(Family::factory()->for($user))->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(self::SET_TRANSACTION_SPLITS, [
            'id' => $transaction->id,
            'splits' => [['family_member_id' => $familyMember->id, 'amount' => 0]],
        ]);

        $response->assertGraphQLValidationKeys(['splits.0.amount']);
        $this->assertDatabaseCount('transaction_splits', 0);
    }

    public function test_update_transaction_to_an_amount_lower_than_its_splits_returns_error_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $transaction = Transaction::factory()->for($user)->create(['amount' => 100]);
        TransactionSplit::factory()
            ->for($transaction)
            ->for(FamilyMember::factory()->for(Family::factory()->for($user)))
            ->create(['amount' => 80]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $accountId: ID!, $currencyCode: String!) {
                updateTransaction(id: $id, input: {
                    account_id: $accountId, type: EXPENSE, amount: 79.99,
                    currency_code: $currencyCode, occurred_at: "2026-10-01 10:00:00"
                }) { id }
            }
        ', [
            'id' => $transaction->id,
            'accountId' => $transaction->account_id,
            'currencyCode' => $transaction->currency->code,
        ]);

        $response->assertGraphQLErrorMessage('The transaction amount cannot be lower than what is already split among family members.');
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'amount' => 100]);
    }
}

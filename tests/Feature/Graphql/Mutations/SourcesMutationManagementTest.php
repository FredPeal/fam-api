<?php

namespace Tests\Feature\Graphql\Mutations;

use App\Models\User;
use Fam\Sources\Models\Source;
use Fam\Sources\Models\SourceType;
use Fam\Transactions\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class SourcesMutationManagementTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_unauthenticated_error_and_creates_nothing(): void
    {
        $sourceType = SourceType::factory()->create();

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($sourceTypeId: ID!) {
                createSource(input: { source_type_id: $sourceTypeId, name: "Gmail" }) { id }
            }
        ', ['sourceTypeId' => $sourceType->id]);

        $response->assertGraphQLErrorMessage('Unauthenticated.');
        $this->assertDatabaseCount('sources', 0);
    }

    public function test_create_source_stores_the_source_of_the_given_type_owned_by_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $sourceType = SourceType::factory()->create(['name' => 'email']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($sourceTypeId: ID!) {
                createSource(input: { source_type_id: $sourceTypeId, name: "Gmail Personal", icon: "mail" }) {
                    name icon sourceType { name } user { id }
                }
            }
        ', ['sourceTypeId' => $sourceType->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.createSource', [
            'name' => 'Gmail Personal',
            'icon' => 'mail',
            'sourceType' => ['name' => 'email'],
            'user' => ['id' => (string) $user->id],
        ]);
        $this->assertDatabaseHas('sources', [
            'user_id' => $user->id,
            'source_type_id' => $sourceType->id,
            'name' => 'Gmail Personal',
            'icon' => 'mail',
        ]);
    }

    public function test_create_source_with_blank_name_returns_validation_error_and_creates_nothing(): void
    {
        $sourceType = SourceType::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($sourceTypeId: ID!) {
                createSource(input: { source_type_id: $sourceTypeId, name: "" }) { id }
            }
        ', ['sourceTypeId' => $sourceType->id]);

        $response->assertGraphQLValidationError('input.name', 'The input.name field is required.');
        $this->assertDatabaseCount('sources', 0);
    }

    public function test_create_source_with_unknown_source_type_returns_validation_error_and_creates_nothing(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation { createSource(input: { source_type_id: 999, name: "Gmail" }) { id } }
        ');

        $response->assertGraphQLValidationError('input.source_type_id', 'The selected input.source type id is invalid.');
        $this->assertDatabaseCount('sources', 0);
    }

    public function test_update_source_changes_the_fields_and_moves_it_to_another_type(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->for($user)->create(['name' => 'Old', 'icon' => 'old']);
        $bankApi = SourceType::factory()->create(['name' => 'bank_api']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $sourceTypeId: ID!) {
                updateSource(id: $id, input: { source_type_id: $sourceTypeId, name: "Banco Popular" }) {
                    name icon sourceType { name }
                }
            }
        ', ['id' => $source->id, 'sourceTypeId' => $bankApi->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.updateSource', [
            'name' => 'Banco Popular',
            'icon' => null,
            'sourceType' => ['name' => 'bank_api'],
        ]);
        $this->assertDatabaseHas('sources', [
            'id' => $source->id,
            'source_type_id' => $bankApi->id,
            'name' => 'Banco Popular',
            'icon' => null,
        ]);
    }

    public function test_update_source_with_unknown_source_type_returns_validation_error_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->for($user)->create(['name' => 'Untouched']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) {
                updateSource(id: $id, input: { source_type_id: 999, name: "Changed" }) { id }
            }
        ', ['id' => $source->id]);

        $response->assertGraphQLValidationError('input.source_type_id', 'The selected input.source type id is invalid.');
        $this->assertDatabaseHas('sources', [
            'id' => $source->id,
            'source_type_id' => $source->source_type_id,
            'name' => 'Untouched',
        ]);
    }

    public function test_update_source_owned_by_another_user_returns_not_found_error_and_changes_nothing(): void
    {
        $otherSource = Source::factory()->create(['name' => 'Untouched']);
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $sourceTypeId: ID!) {
                updateSource(id: $id, input: { source_type_id: $sourceTypeId, name: "Hijacked" }) { id }
            }
        ', ['id' => $otherSource->id, 'sourceTypeId' => $otherSource->source_type_id]);

        $response->assertGraphQLErrorMessage('Source not found.');
        $this->assertDatabaseHas('sources', ['id' => $otherSource->id, 'name' => 'Untouched']);
    }

    public function test_delete_source_removes_the_owned_source_and_keeps_its_transactions_without_a_source(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->for($user)->create();
        $transaction = Transaction::factory()->for($user)->create(['source_id' => $source->id]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteSource(id: $id) }
        ', ['id' => $source->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.deleteSource', true);
        $this->assertModelMissing($source);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'source_id' => null]);
    }

    public function test_delete_source_owned_by_another_user_returns_not_found_error_and_keeps_it(): void
    {
        $otherSource = Source::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteSource(id: $id) }
        ', ['id' => $otherSource->id]);

        $response->assertGraphQLErrorMessage('Source not found.');
        $this->assertModelExists($otherSource);
    }
}

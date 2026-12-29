<?php

namespace Tests\Feature\Graphql\Mutations;

use App\Models\User;
use Fam\Categories\Models\Category;
use Fam\Merchants\Models\Merchant;
use Fam\Transactions\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class MerchantsMutationManagementTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_unauthenticated_error_and_creates_nothing(): void
    {
        $category = Category::factory()->create();

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Supermarket" }) { id }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLErrorMessage('Unauthenticated.');
        $this->assertDatabaseCount('merchants', 0);
    }

    public function test_create_merchant_stores_the_merchant_in_the_owned_category_with_the_given_code(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create(['name' => 'Groceries']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Supermarket", code: "super", description: "Weekly shopping" }) {
                    code name description category { name }
                }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.createMerchant', [
            'code' => 'super',
            'name' => 'Supermarket',
            'description' => 'Weekly shopping',
            'category' => ['name' => 'Groceries'],
        ]);
        $this->assertDatabaseHas('merchants', [
            'category_id' => $category->id,
            'code' => 'super',
            'name' => 'Supermarket',
            'description' => 'Weekly shopping',
        ]);
    }

    public function test_create_merchant_without_code_generates_a_slug_from_the_name(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Super Mercado Nacional" }) { code }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.createMerchant.code', 'super-mercado-nacional');
    }

    public function test_create_merchant_without_code_suffixes_the_slug_when_it_is_already_taken(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        Merchant::factory()->create(['code' => 'supermarket']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Supermarket" }) { code }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.createMerchant.code', 'supermarket-2');
    }

    public function test_create_merchant_with_blank_name_returns_validation_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "" }) { id }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLValidationError('input.name', 'The input.name field is required.');
        $this->assertDatabaseCount('merchants', 0);
    }

    public function test_create_merchant_with_a_code_already_in_use_returns_error_and_creates_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        Merchant::factory()->create(['code' => 'super']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Supermarket", code: "super" }) { id }
            }
        ', ['categoryId' => $category->id]);

        $response->assertGraphQLErrorMessage('A merchant with the code "super" already exists.');
        $this->assertDatabaseCount('merchants', 1);
    }

    public function test_create_merchant_in_a_category_owned_by_another_user_returns_not_found_error_and_creates_nothing(): void
    {
        $otherCategory = Category::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($categoryId: ID!) {
                createMerchant(input: { category_id: $categoryId, name: "Supermarket" }) { id }
            }
        ', ['categoryId' => $otherCategory->id]);

        $response->assertGraphQLErrorMessage('Category not found.');
        $this->assertDatabaseCount('merchants', 0);
    }

    public function test_update_merchant_changes_the_owned_merchant_and_moves_it_to_another_owned_category(): void
    {
        $user = User::factory()->create();
        $merchant = Merchant::factory()
            ->for(Category::factory()->for($user))
            ->create(['code' => 'old', 'name' => 'Old', 'description' => 'Old description']);
        $transport = Category::factory()->for($user)->create(['name' => 'Transport']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $categoryId: ID!) {
                updateMerchant(id: $id, input: { category_id: $categoryId, name: "Taxi", code: "taxi" }) {
                    code name description category { name }
                }
            }
        ', ['id' => $merchant->id, 'categoryId' => $transport->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.updateMerchant', [
            'code' => 'taxi',
            'name' => 'Taxi',
            'description' => null,
            'category' => ['name' => 'Transport'],
        ]);
        $this->assertDatabaseHas('merchants', [
            'id' => $merchant->id,
            'category_id' => $transport->id,
            'code' => 'taxi',
            'name' => 'Taxi',
            'description' => null,
        ]);
    }

    public function test_update_merchant_without_code_keeps_the_current_code(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        $merchant = Merchant::factory()->for($category)->create(['code' => 'super', 'name' => 'Supermarket']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $categoryId: ID!) {
                updateMerchant(id: $id, input: { category_id: $categoryId, name: "Renamed" }) { code name }
            }
        ', ['id' => $merchant->id, 'categoryId' => $category->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.updateMerchant', ['code' => 'super', 'name' => 'Renamed']);
    }

    public function test_update_merchant_to_a_code_already_in_use_returns_error_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        Merchant::factory()->create(['code' => 'taken']);
        $merchant = Merchant::factory()->for($category)->create(['code' => 'mine', 'name' => 'Untouched']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $categoryId: ID!) {
                updateMerchant(id: $id, input: { category_id: $categoryId, name: "Changed", code: "taken" }) { id }
            }
        ', ['id' => $merchant->id, 'categoryId' => $category->id]);

        $response->assertGraphQLErrorMessage('A merchant with the code "taken" already exists.');
        $this->assertDatabaseHas('merchants', ['id' => $merchant->id, 'code' => 'mine', 'name' => 'Untouched']);
    }

    public function test_update_merchant_to_a_category_owned_by_another_user_returns_not_found_error_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        $merchant = Merchant::factory()->for($category)->create(['name' => 'Untouched']);
        $otherCategory = Category::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $categoryId: ID!) {
                updateMerchant(id: $id, input: { category_id: $categoryId, name: "Changed" }) { id }
            }
        ', ['id' => $merchant->id, 'categoryId' => $otherCategory->id]);

        $response->assertGraphQLErrorMessage('Category not found.');
        $this->assertDatabaseHas('merchants', ['id' => $merchant->id, 'category_id' => $category->id, 'name' => 'Untouched']);
    }

    public function test_update_merchant_owned_by_another_user_returns_not_found_error_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create();
        $otherMerchant = Merchant::factory()->create(['name' => 'Untouched']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!, $categoryId: ID!) {
                updateMerchant(id: $id, input: { category_id: $categoryId, name: "Hijacked" }) { id }
            }
        ', ['id' => $otherMerchant->id, 'categoryId' => $category->id]);

        $response->assertGraphQLErrorMessage('Merchant not found.');
        $this->assertDatabaseHas('merchants', ['id' => $otherMerchant->id, 'name' => 'Untouched']);
    }

    public function test_delete_merchant_removes_the_owned_merchant_and_keeps_its_transactions_without_a_merchant(): void
    {
        $user = User::factory()->create();
        $merchant = Merchant::factory()->for(Category::factory()->for($user))->create();
        $transaction = Transaction::factory()->for($user)->create(['merchant_id' => $merchant->id]);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteMerchant(id: $id) }
        ', ['id' => $merchant->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.deleteMerchant', true);
        $this->assertModelMissing($merchant);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'merchant_id' => null]);
    }

    public function test_delete_merchant_owned_by_another_user_returns_not_found_error_and_keeps_it(): void
    {
        $otherMerchant = Merchant::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            mutation ($id: ID!) { deleteMerchant(id: $id) }
        ', ['id' => $otherMerchant->id]);

        $response->assertGraphQLErrorMessage('Merchant not found.');
        $this->assertModelExists($otherMerchant);
    }
}

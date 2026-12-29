<?php

namespace Tests\Feature\Graphql\Queries;

use App\Models\User;
use Database\Seeders\SourceTypeSeeder;
use Fam\Sources\Models\Source;
use Fam\Sources\Models\SourceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class SourcesQueriesTest extends TestCase
{
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_unauthenticated_error(): void
    {
        $response = $this->graphQL(/** @lang GraphQL */ '
            { sources { id } }
        ');

        $response->assertGraphQLErrorMessage('Unauthenticated.');
    }

    public function test_sources_returns_only_the_sources_owned_by_the_authenticated_user_sorted_by_name_with_their_type(): void
    {
        $user = User::factory()->create();
        $manual = SourceType::factory()->create(['name' => 'manual']);
        Source::factory()->for($user)->for($manual)->create(['name' => 'Manual']);
        Source::factory()->for($user)->for($manual)->create(['name' => 'Gmail']);
        Source::factory()->create(['name' => 'Someone else']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            { sources { name sourceType { name } } }
        ');

        $response->assertGraphQLErrorFree();
        $this->assertSame([
            ['name' => 'Gmail', 'sourceType' => ['name' => 'manual']],
            ['name' => 'Manual', 'sourceType' => ['name' => 'manual']],
        ], $response->json('data.sources'));
    }

    public function test_source_returns_the_owned_source_with_its_type(): void
    {
        $user = User::factory()->create();
        $email = SourceType::factory()->create(['name' => 'email']);
        $source = Source::factory()->for($user)->for($email)->create(['name' => 'Gmail', 'icon' => 'mail']);
        Sanctum::actingAs($user);

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID!) { source(id: $id) { name icon sourceType { name } } }
        ', ['id' => $source->id]);

        $response->assertGraphQLErrorFree();
        $response->assertJsonPath('data.source', [
            'name' => 'Gmail',
            'icon' => 'mail',
            'sourceType' => ['name' => 'email'],
        ]);
    }

    public function test_source_owned_by_another_user_returns_not_found_error(): void
    {
        $otherSource = Source::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID!) { source(id: $id) { id } }
        ', ['id' => $otherSource->id]);

        $response->assertGraphQLErrorMessage('Source not found.');
    }

    public function test_source_types_returns_the_seeded_types_in_seed_order(): void
    {
        $this->seed(SourceTypeSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $response = $this->graphQL(/** @lang GraphQL */ '
            { sourceTypes { name icon } }
        ');

        $response->assertGraphQLErrorFree();
        $this->assertSame(SourceTypeSeeder::SOURCE_TYPES, $response->json('data.sourceTypes'));
    }
}

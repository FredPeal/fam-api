<?php

declare(strict_types=1);

namespace App\Graphql\Queries;

use App\Models\User;
use Fam\Sources\Models\Source;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Collection;

final class SourcesQueries
{
    /**
     * List every source owned by the authenticated user.
     *
     * @param  array{}  $args
     * @return Collection<int, Source>
     */
    public function sources(mixed $root, array $args): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        return Source::query()
            ->ownedBy($user)
            ->orderBy('name')
            ->get();
    }

    /**
     * Find a source owned by the authenticated user.
     *
     * @param  array{id: int|string}  $args
     */
    public function source(mixed $root, array $args): Source
    {
        /** @var User $user */
        $user = auth()->user();

        return Source::query()
            ->ownedBy($user)
            ->findOr($args['id'], fn () => throw new Error('Source not found.'));
    }
}

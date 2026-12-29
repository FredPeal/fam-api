<?php

declare(strict_types=1);

namespace App\Graphql\Queries;

use Fam\Families\Models\MemberType;
use Illuminate\Database\Eloquent\Collection;

final class MemberTypesQueries
{
    /**
     * List the available member types.
     *
     * @param  array{}  $args
     * @return Collection<int, MemberType>
     */
    public function memberTypes(mixed $root, array $args): Collection
    {
        return MemberType::query()->orderBy('id')->get();
    }
}

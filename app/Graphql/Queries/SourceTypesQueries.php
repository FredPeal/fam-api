<?php

declare(strict_types=1);

namespace App\Graphql\Queries;

use Fam\Sources\Models\SourceType;
use Illuminate\Database\Eloquent\Collection;

final class SourceTypesQueries
{
    /**
     * List the available source types.
     *
     * @param  array{}  $args
     * @return Collection<int, SourceType>
     */
    public function sourceTypes(mixed $root, array $args): Collection
    {
        return SourceType::query()->orderBy('id')->get();
    }
}

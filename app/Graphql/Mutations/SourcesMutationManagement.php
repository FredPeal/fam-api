<?php

declare(strict_types=1);

namespace App\Graphql\Mutations;

use App\Models\User;
use Fam\Sources\Actions\CreateSource;
use Fam\Sources\Actions\DeleteSource;
use Fam\Sources\Actions\UpdateSource;
use Fam\Sources\DataTransferObject\Source as SourceDto;
use Fam\Sources\Models\Source;
use Fam\Sources\Models\SourceType;
use GraphQL\Error\Error;

final class SourcesMutationManagement
{
    /**
     * @param  array{source_type_id: int|string, name: string, icon?: string|null}  $args
     */
    public function create(mixed $root, array $args): Source
    {
        /** @var User $user */
        $user = auth()->user();

        return (new CreateSource($this->sourceDto($user, $args)))->execute($args);
    }

    /**
     * @param  array{id: int|string, source_type_id: int|string, name: string, icon?: string|null}  $args
     */
    public function update(mixed $root, array $args): Source
    {
        /** @var User $user */
        $user = auth()->user();
        $source = $this->ownedSource($user, $args['id']);

        return (new UpdateSource($source, $this->sourceDto($user, $args)))->execute($args);
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args): bool
    {
        /** @var User $user */
        $user = auth()->user();
        $source = $this->ownedSource($user, $args['id']);

        return (new DeleteSource($source))->execute($args);
    }

    /**
     * @param  array{source_type_id: int|string, name: string, icon?: string|null}  $args
     */
    private function sourceDto(User $user, array $args): SourceDto
    {
        return new SourceDto(
            user: $user,
            sourceType: SourceType::query()->findOrFail($args['source_type_id']),
            name: $args['name'],
            icon: $args['icon'] ?? null,
        );
    }

    private function ownedSource(User $user, int|string $id): Source
    {
        return Source::query()
            ->ownedBy($user)
            ->findOr($id, fn () => throw new Error('Source not found.'));
    }
}

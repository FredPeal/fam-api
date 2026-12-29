<?php

declare(strict_types=1);

namespace App\Graphql\Mutations;

use App\Models\User;
use Fam\Categories\Models\Category;
use Fam\Merchants\Actions\CreateMerchant;
use Fam\Merchants\Actions\DeleteMerchant;
use Fam\Merchants\Actions\UpdateMerchant;
use Fam\Merchants\DataTransferObject\Merchant as MerchantDto;
use Fam\Merchants\Models\Merchant;
use GraphQL\Error\Error;

final class MerchantsMutationManagement
{
    /**
     * @param  array{category_id: int|string, name: string, code?: string|null, description?: string|null}  $args
     */
    public function create(mixed $root, array $args): Merchant
    {
        /** @var User $user */
        $user = auth()->user();

        return (new CreateMerchant($this->merchantDto($user, $args)))->execute($args);
    }

    /**
     * @param  array{id: int|string, category_id: int|string, name: string, code?: string|null, description?: string|null}  $args
     */
    public function update(mixed $root, array $args): Merchant
    {
        /** @var User $user */
        $user = auth()->user();
        $merchant = $this->ownedMerchant($user, $args['id']);

        return (new UpdateMerchant($merchant, $this->merchantDto($user, $args)))->execute($args);
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args): bool
    {
        /** @var User $user */
        $user = auth()->user();
        $merchant = $this->ownedMerchant($user, $args['id']);

        return (new DeleteMerchant($merchant))->execute($args);
    }

    /**
     * @param  array{category_id: int|string, name: string, code?: string|null, description?: string|null}  $args
     */
    private function merchantDto(User $user, array $args): MerchantDto
    {
        return new MerchantDto(
            category: Category::query()
                ->ownedBy($user)
                ->findOr($args['category_id'], fn () => throw new Error('Category not found.')),
            name: $args['name'],
            code: $args['code'] ?? null,
            description: $args['description'] ?? null,
        );
    }

    private function ownedMerchant(User $user, int|string $id): Merchant
    {
        return Merchant::query()
            ->ownedBy($user)
            ->findOr($id, fn () => throw new Error('Merchant not found.'));
    }
}

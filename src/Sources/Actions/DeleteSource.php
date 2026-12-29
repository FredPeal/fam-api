<?php

declare(strict_types=1);

namespace Fam\Sources\Actions;

use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Sources\Models\Source;
use Override;

class DeleteSource implements ActionInterface
{
    public function __construct(public Source $source) {}

    /**
     * Delete the source. Its transactions are kept and lose the reference to it.
     */
    #[Override]
    public function execute(array $params): bool
    {
        return (bool) $this->source->delete();
    }
}

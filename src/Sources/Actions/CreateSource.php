<?php

declare(strict_types=1);

namespace Fam\Sources\Actions;

use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Sources\DataTransferObject\Source as SourceDto;
use Fam\Sources\Models\Source;
use Override;

class CreateSource implements ActionInterface
{
    public function __construct(public SourceDto $sourceDto) {}

    /**
     * Create the source for the user.
     */
    #[Override]
    public function execute(array $params): Source
    {
        return Source::create([
            'user_id' => $this->sourceDto->user->id,
            'source_type_id' => $this->sourceDto->sourceType->id,
            'name' => $this->sourceDto->name,
            'icon' => $this->sourceDto->icon,
        ]);
    }
}

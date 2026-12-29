<?php

declare(strict_types=1);

namespace Fam\Sources\Actions;

use Fam\Contracts\Interfaces\ActionInterface;
use Fam\Sources\DataTransferObject\Source as SourceDto;
use Fam\Sources\Models\Source;
use Override;

class UpdateSource implements ActionInterface
{
    public function __construct(
        public Source $source,
        public SourceDto $sourceDto,
    ) {}

    /**
     * Update the source, including the type it belongs to.
     */
    #[Override]
    public function execute(array $params): Source
    {
        $this->source->update([
            'source_type_id' => $this->sourceDto->sourceType->id,
            'name' => $this->sourceDto->name,
            'icon' => $this->sourceDto->icon,
        ]);

        return $this->source;
    }
}

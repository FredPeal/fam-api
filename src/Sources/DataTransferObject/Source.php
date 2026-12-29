<?php

declare(strict_types=1);

namespace Fam\Sources\DataTransferObject;

use App\Models\User;
use Fam\Sources\Models\SourceType;
use Spatie\LaravelData\Data;

class Source extends Data
{
    public function __construct(
        public User $user,
        public SourceType $sourceType,
        public string $name,
        public ?string $icon = null,
    ) {}
}

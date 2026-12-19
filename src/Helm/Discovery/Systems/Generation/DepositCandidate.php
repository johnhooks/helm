<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use Helm\Generation\ResourceType;

/** Starting reserves before any extraction. */
final readonly class DepositCandidate
{
    public function __construct(
        public string $key,
        public ResourceType $resource,
        public int $initialUnits,
    ) {
    }
}

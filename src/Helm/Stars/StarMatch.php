<?php

declare(strict_types=1);

namespace Helm\Stars;

final readonly class StarMatch
{
    public function __construct(
        public int $nodeId,
        public string $catalogId,
        public string $name,
    ) {
    }
}

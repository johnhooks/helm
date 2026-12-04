<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Contracts;

interface SystemCatalog
{
    /** @return list<array<string, mixed>> */
    public function candidates(int $nodeId): array;
}

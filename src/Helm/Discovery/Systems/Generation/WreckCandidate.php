<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

/** Starting equipment before any salvage. */
final readonly class WreckCandidate
{
    public const LABEL = 'Abandoned survey ship';

    public function __construct(
        public string $key,
        public string $moduleSlug,
        public string $label = self::LABEL,
    ) {
    }
}

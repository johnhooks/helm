<?php

declare(strict_types=1);

namespace Helm\Navigation;

/** A visible node. Public locations need no discovery timestamp. */
final readonly class UserNode
{
    public function __construct(
        public Node $node,
        public ?string $discoveredAt,
    ) {
    }
}

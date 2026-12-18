<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\ShipLink\Models\Action;
use Throwable;

/**
 * All rows claimed in one transaction, including rows blocked during decoding.
 */
final readonly class ActionClaims
{
    /**
     * @param list<Action> $actions
     * @param array<int, Throwable> $unreadable Errors keyed by action ID.
     */
    public function __construct(
        public array $actions,
        public array $unreadable = [],
    ) {
    }

    public function count(): int
    {
        return count($this->actions) + count($this->unreadable);
    }
}

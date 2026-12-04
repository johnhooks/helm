<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;

/**
 * Shared availability rules for observing and recovering an explicitly registered wreck.
 * @phpstan-import-type Wreck from DiscoveryRepository
 */
final class SalvageEligibility
{
    /** @param Wreck $wreck */
    public function allows(array $wreck, int $nodeId): bool
    {
        $ship = $wreck['ship'];
        return $wreck['status'] === 'salvageable' && $ship !== null && $ship['owner_id'] === 0
            && $ship['node_id'] === $nodeId && $ship['current_action_id'] === null;
    }
}

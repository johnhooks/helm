<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** @phpstan-import-type Observation from DiscoveryRepository */
final class SystemOperationValidator
{
    public function __construct(private readonly SystemCatalog $catalog, private readonly DiscoveryService $discoveries)
    {
    }

    /** @param list<string> $allowed */
    public function validateContext(Action $action, Ship $ship, array $allowed): void
    {
        $params = $action->params;
        $nodeId = $params['node_id'] ?? null;
        if (array_diff(array_keys($params), $allowed) !== [] || !is_int($nodeId) || $nodeId !== $ship->getState()->node_id) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Supply the ship’s current node_id and only supported action parameters.', 'helm'));
        }
        if ($this->catalog->candidates($nodeId) === []) {
            throw new ActionException(ErrorCode::SystemNotFound, __('This action requires a star system.', 'helm'));
        }
        if ($ship->hull()->isDestroyed() || $ship->power()->isDepleted()) {
            throw new ActionException(ErrorCode::ShipInvalidState, __('The ship cannot operate in its current condition.', 'helm'));
        }
    }

    /** @return Observation */
    public function knownTarget(Ship $ship, string $key, string $kind): array
    {
        $find = $this->discoveries->findKnownTarget($ship->getOwnerId(), (int) $ship->getState()->node_id, $key, $kind);
        if ($find === null) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Discover this target in the current system first.', 'helm'));
        }
        return $find;
    }

    public function validateKnownTarget(Action $action, Ship $ship, string $kind): void
    {
        $key = $action->params['discovery_key'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new ActionException(ErrorCode::NavigationMissingTarget, __('Select a known discovery.', 'helm'));
        }
        $this->knownTarget($ship, $key, $kind);
    }
}

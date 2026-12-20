<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Observation;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class SystemOperationValidator
{
    public function __construct(
        private readonly SystemCatalog $catalog,
        private readonly DiscoveryService $discoveries,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param list<string> $allowed */
    public function validateContext(Action $action, Ship $ship, array $allowed): void
    {
        $params = $action->params;
        $nodeId = $params['node_id'] ?? null;
        if (array_diff(array_keys($params), $allowed) !== [] || !is_int($nodeId) || $nodeId !== $ship->getState()->node_id) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Supply the ship’s current node_id and only supported action parameters.', 'helm'));
        }
        try {
            $star = $this->catalog->star($nodeId);
        } catch (RuntimeException $error) {
            $this->failTargetRead($ship, $error);
        }
        if ($star === null) {
            throw new ActionException(ErrorCode::SystemNotFound, __('This action requires a star system.', 'helm'));
        }
        if ($ship->hull()->isDestroyed() || $ship->power()->isDepleted()) {
            throw new ActionException(ErrorCode::ShipInvalidState, __('The ship cannot operate in its current condition.', 'helm'));
        }
    }

    public function knownTarget(Ship $ship, string $key, DiscoveryKind $kind): Observation
    {
        $find = $this->discoveries->findKnownTarget($ship->getOwnerId(), (int) $ship->getState()->node_id, $key, $kind);
        if ($find === null) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Discover this target in the current system first.', 'helm'));
        }
        return $find;
    }

    public function validateKnownTarget(Action $action, Ship $ship, DiscoveryKind $kind): void
    {
        $key = $action->params['discovery_key'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new ActionException(ErrorCode::NavigationMissingTarget, __('Select a known discovery.', 'helm'));
        }
        try {
            $this->knownTarget($ship, $key, $kind);
        } catch (ActionException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            $this->failTargetRead($ship, $error);
        }
    }

    /**
     * Translate read failures only for previews and submissions. The worker must be able to retry them.
     */
    public function failTargetRead(Ship $ship, RuntimeException $error): never
    {
        $this->logger->error('Operation {event} failed', [
            'event' => 'system.target_read_failed',
            'ship_id' => $ship->getId(),
            'node_id' => $ship->getState()->node_id,
            'user_id' => $ship->getOwnerId(),
            'exception' => $error,
        ]);
        throw new ActionException(ErrorCode::SystemExplorationReadFailed, __('Unable to load system records.', 'helm'), $error);
    }
}

<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Jump;

use Helm\Core\ErrorCode;
use Helm\Navigation\UserEdge;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/**
 * Validates jump actions.
 *
 * Checks:
 * - Source and target nodes are specified
 * - Ship has a current position
 * - Ship is not already at target
 * - Planned route edge IDs are known by the ship owner and connect in order
 */
final class Validator implements ActionValidator
{
    public function validate(Action $action, Ship $ship): void
    {
        $this->route($ship, Params::fromArray($action->params));
    }

    /**
     * @return list<UserEdge>
     */
    public function route(Ship $ship, Params $params): array
    {
        $fromNodeId = $params->fromNodeId;
        $targetNodeId = $params->targetNodeId;
        $route = $params->route;

        if ($fromNodeId === null || $targetNodeId === null) {
            throw new ActionException(
                ErrorCode::NavigationMissingTarget,
                __('No destination selected', 'helm')
            );
        }

        $currentNodeId = $ship->navigation()->getCurrentPosition();

        if ($currentNodeId === null) {
            throw new ActionException(
                ErrorCode::ShipNoPosition,
                __('Ship must be at a location before jumping', 'helm')
            );
        }

        if ($fromNodeId !== $currentNodeId) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                __('Route plan does not start at current position', 'helm')
            );
        }

        if ($currentNodeId === $targetNodeId) {
            throw new ActionException(
                ErrorCode::NavigationAlreadyAtTarget,
                __('Already at this location', 'helm')
            );
        }

        if ($route === null || $route === [] || min($route) <= 0) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                __('Route plan is invalid', 'helm')
            );
        }

        $edges = $ship->navigation()->getRouteEdges($fromNodeId, $targetNodeId, $route);
        if (is_wp_error($edges)) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                $edges->get_error_message()
            );
        }

        return $edges;
    }
}

<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use Helm\Core\ErrorCode;
use Helm\Navigation\NavigationService;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

/**
 * Validates route scan actions.
 *
 * Checks:
 * - Target node is specified and exists
 * - Ship has a current position at a valid node
 * - A submitted origin matches the ship's current position
 * - Ship is not already at target
 *
 * Validates the submitted `source_node_id`, or captures the ship position
 * when the origin is omitted. No second origin parameter is added.
 */
final class Validator implements ActionValidator
{
    public function __construct(
        private readonly NavigationService $navigationService,
    ) {
    }

    public function validate(Action $action, Ship $ship): void
    {
        if (!in_array($action->params['intensity'] ?? 'normal', ['economy', 'normal', 'fast'], true)) {
            throw new ActionException(ErrorCode::ShipInvalidState, __('Unknown scan intensity.', 'helm'));
        }
        $targetNodeId = $action->get('target_node_id');

        if ($targetNodeId === null) {
            throw new ActionException(
                ErrorCode::NavigationMissingTarget,
                __('No destination selected', 'helm')
            );
        }

        $currentNodeId = $ship->navigation()->getCurrentPosition();

        if ($currentNodeId === null) {
            throw new ActionException(
                ErrorCode::ShipNoPosition,
                __('Ship must be at a location before scanning', 'helm')
            );
        }

        $params = $action->params;
        if (array_key_exists('source_node_id', $params)) {
            $submittedOrigin = $params['source_node_id'];
            if (
                (!is_int($submittedOrigin) && !is_string($submittedOrigin))
                || filter_var($submittedOrigin, FILTER_VALIDATE_INT) !== $currentNodeId
            ) {
                throw new ActionException(
                    ErrorCode::NavigationInvalidNode,
                    __('Scan origin does not match the ship\'s current position. Refresh the scan and try again.', 'helm')
                );
            }
        }
        $params['source_node_id'] = $currentNodeId;
        $action->params = $params;

        $targetNodeId = (int) $targetNodeId;

        if ($currentNodeId === $targetNodeId) {
            throw new ActionException(
                ErrorCode::NavigationAlreadyAtTarget,
                __('Already at this location', 'helm')
            );
        }

        try {
            $origin = $this->navigationService->getVisibleNode($ship->getOwnerId(), $currentNodeId);
            $target = $this->navigationService->getVisibleNode($ship->getOwnerId(), $targetNodeId);
        } catch (RuntimeException $error) {
            throw new ActionException(
                ErrorCode::NavigationNodeReadFailed,
                __('Unable to verify scan locations. Try again later.', 'helm'),
                $error
            );
        }

        if ($origin === null) {
            throw new ActionException(
                ErrorCode::NavigationInvalidNode,
                __('Ship is not at a valid navigation node', 'helm')
            );
        }

        if ($target === null) {
            throw new ActionException(
                ErrorCode::NavigationInvalidTarget,
                __('Destination is not a valid navigation node', 'helm')
            );
        }
    }
}

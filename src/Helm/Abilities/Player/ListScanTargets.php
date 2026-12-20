<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\NavigationService;
use Helm\Navigation\NearbyStar;
use Helm\ShipLink\ShipFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

final class ListScanTargets
{
    public function __construct(
        private readonly ShipFactory $ships,
        private readonly NavigationService $navigation,
        private readonly UserEdgeRepository $edges,
        private readonly PlayerPermissions $permissions,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $page = ['type' => 'integer', 'minimum' => 1, 'default' => 1];
        $perPage = ['type' => 'integer', 'minimum' => 1, 'maximum' => UserEdgeRepository::MAX_NODE_IDS, 'default' => 20];
        $ship = ['ship_id' => $id];

        wp_register_ability('helm/list-scan-targets', [
            'label' => __('List nearby scan targets', 'helm'),
            'description' => __('List nearby star systems with navigation coordinates, nearest first. Defaults to this ship\'s sensor reference range; radius_ly can widen the search to 100. This listing radius is not a scan eligibility limit: more distant targets remain valid but may be impractically slow. has_discovered_route indicates a direct connection from the current node discovered by this player, not indirect reachability or previous scan attempts. has_any_discovered_route indicates any edge discovered by this player touching the target, even in a disconnected part of the graph.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => $ship + ['page' => $page, 'per_page' => $perPage, 'radius_ly' => ['type' => 'number', 'minimum' => 0.001, 'maximum' => 100]],
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => Schemas::collection('targets', [
                'type' => 'object',
                'properties' => ['node_id' => $id, 'name' => ['type' => 'string'], 'position' => Schemas::position(), 'distance_ly' => ['type' => 'number'], 'has_discovered_route' => ['type' => 'boolean'], 'has_any_discovered_route' => ['type' => 'boolean']],
                'required' => ['node_id', 'name', 'position', 'distance_ly', 'has_discovered_route', 'has_any_discovered_route'],
            ]),
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => true,
                    'destructive' => false,
                    'idempotent' => true,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        try {
            return $this->targets($input);
        } catch (HelmException $error) {
            return $error->toRestError();
        } catch (RuntimeException $error) {
            $this->logger->error('Failed to load scan targets for ship {ship_id}', [
                'ship_id' => (int) $input['ship_id'],
                'exception' => $error,
            ]);
            return ErrorCode::NavigationNodeReadFailed->error(
                __('Unable to load nearby stars. Try again later.', 'helm'),
                ['status' => ErrorCode::NavigationNodeReadFailed->httpStatus()]
            );
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function targets(array $input): array
    {
        $ship = $this->ships->build((int) $input['ship_id']);
        $nodeId = $ship->navigation()->getCurrentPosition();
        $targets = $nodeId === null ? [] : $this->navigation->getNearbyStars($ship->getOwnerId(), $nodeId, (float) ($input['radius_ly'] ?? $ship->sensors()->getRange()));
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 20);
        $pageTargets = array_slice($targets, ($page - 1) * $perPage, $perPage);
        $targetIds = array_map(static fn (NearbyStar $target): int => $target->node->id, $pageTargets);
        $discovered = $nodeId === null || $pageTargets === [] ? [] : $this->edges->discoveredTargets(
            get_current_user_id(),
            $nodeId,
            $targetIds
        );
        $known = array_fill_keys($discovered, true);
        $anyKnown = array_fill_keys(
            $targetIds === [] ? [] : $this->edges->nodesWithDiscoveredEdges(get_current_user_id(), $targetIds),
            true
        );
        return [
            'targets' => array_map(static fn (NearbyStar $target): array => [
                'node_id' => $target->node->id,
                'name' => $target->star->displayName(),
                'distance_ly' => $target->distance,
                'position' => ['x' => $target->node->x, 'y' => $target->node->y, 'z' => $target->node->z],
                'has_discovered_route' => isset($known[$target->node->id]),
                'has_any_discovered_route' => isset($anyKnown[$target->node->id]),
            ], $pageTargets),
            'total' => count($targets), 'page' => $page,
            'has_more' => $page * $perPage < count($targets),
        ];
    }
}

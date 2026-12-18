<?php

declare(strict_types=1);

namespace Helm\Navigation;

use Helm\Celestials\CelestialRepository;
use Helm\Celestials\CelestialType;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Stars\StarRepository;
use InvalidArgumentException;
use WP_Error;

/**
 * Graph operations for navigation.
 *
 * Pure infrastructure - no knowledge of ships, power, or core life.
 * Takes primitives, returns results.
 */
class NavigationService
{
    public const MAX_PATH_EXPANSIONS = 1000;

    public function __construct(
        private readonly NavComputer $navComputer,
        private readonly NodeRepository $nodeRepository,
        private readonly UserNodeRepository $userNodes,
        private readonly UserEdgeRepository $userEdgeRepository,
        private readonly RouteRepository $routeRepository,
        private readonly StarRepository $starRepository,
        private readonly CelestialRepository $celestialRepository,
    ) {
    }

    /**
     * Find the shortest player-discovered path without changing navigation state.
     * Equal distances retain discovery/queue order, as in the frontend search.
     * The expansion limit counts nodes whose adjacent edges are loaded.
     */
    public function findKnownPath(
        int $userId,
        int $fromNodeId,
        int $targetNodeId,
        int $maxExpansions = self::MAX_PATH_EXPANSIONS,
    ): KnownPathResult|WP_Error {
        if ($maxExpansions < 1 || $maxExpansions > self::MAX_PATH_EXPANSIONS) {
            throw new InvalidArgumentException('Path expansion limit must be between 1 and ' . self::MAX_PATH_EXPANSIONS . '.');
        }
        if ($this->getVisibleNode($userId, $fromNodeId) === null) {
            return ErrorCode::NavigationInvalidNode->error(__('Origin node does not exist.', 'helm'), ['node_id' => $fromNodeId]);
        }
        if ($this->getVisibleNode($userId, $targetNodeId) === null) {
            return ErrorCode::NavigationInvalidTarget->error(__('Target node does not exist.', 'helm'), ['node_id' => $targetNodeId]);
        }
        if ($fromNodeId === $targetNodeId) {
            return new KnownPathResult(true, false, [$fromNodeId], [], 0.0, null);
        }

        $distances = [$fromNodeId => 0.0];
        $previous = [];
        $visited = [];
        $queue = [$fromNodeId => true];
        // Cache both directions in encounter order, matching frontend adjacency.
        $adjacency = [];
        while ($queue !== []) {
            $current = null;
            $closest = INF;
            foreach ($queue as $nodeId => $_) {
                if ($distances[$nodeId] < $closest) {
                    $current = $nodeId;
                    $closest = $distances[$nodeId];
                }
            }
            if ($current === null) {
                break;
            }
            unset($queue[$current]);
            if ($current === $targetNodeId) {
                $nodeIds = [$current];
                $edgeIds = [];
                while ($current !== $fromNodeId) {
                    $step = $previous[$current];
                    array_unshift($edgeIds, $step['edge']);
                    $current = $step['node'];
                    array_unshift($nodeIds, $current);
                }
                return new KnownPathResult(true, count($edgeIds) === 1, $nodeIds, $edgeIds, $closest, $nodeIds[1]);
            }
            if (count($visited) >= $maxExpansions) {
                return ErrorCode::NavigationSearchLimit->error(
                    __('Path search reached its expansion limit; reachability is undetermined.', 'helm'),
                    ['from_node_id' => $fromNodeId, 'target_node_id' => $targetNodeId, 'max_expansions' => $maxExpansions]
                );
            }
            $visited[$current] = true;
            foreach ($this->userEdgeRepository->fromNode($userId, $current) as $edge) {
                $adjacency[$edge->nodeAId][$edge->edgeId] = ['node' => $edge->nodeBId, 'edge' => $edge->edgeId, 'distance' => $edge->distance];
                $adjacency[$edge->nodeBId][$edge->edgeId] = ['node' => $edge->nodeAId, 'edge' => $edge->edgeId, 'distance' => $edge->distance];
            }
            foreach ($adjacency[$current] ?? [] as $neighbor) {
                $next = $neighbor['node'];
                if (isset($visited[$next])) {
                    continue;
                }
                $distance = $closest + $neighbor['distance'];
                if ($distance < ($distances[$next] ?? INF)) {
                    $distances[$next] = $distance;
                    $previous[$next] = ['node' => $current, 'edge' => $neighbor['edge']];
                    $queue[$next] = true;
                }
            }
        }
        return new KnownPathResult(false, false, [], [], 0.0, null);
    }

    /**
     * Get edge information between two nodes.
     *
     * Validates that both nodes exist and are connected.
     *
     * @param int $fromNodeId Starting node
     * @param int $toNodeId Target node
     * @return EdgeInfo|WP_Error Edge info on success, error if invalid
     */
    public function getEdgeInfo(int $userId, int $fromNodeId, int $toNodeId): EdgeInfo|WP_Error
    {
        $fromNode = $this->getVisibleNode($userId, $fromNodeId);
        if ($fromNode === null) {
            return ErrorCode::NavigationInvalidNode->error(
                __('Current position is not a valid node', 'helm')
            );
        }

        $toNode = $this->getVisibleNode($userId, $toNodeId);
        if ($toNode === null) {
            return ErrorCode::NavigationInvalidTarget->error(
                __('Target node does not exist', 'helm')
            );
        }

        foreach ($this->userEdgeRepository->fromNode($userId, $fromNodeId) as $edge) {
            if ($fromNodeId !== $toNodeId && ($edge->nodeAId === $toNodeId || $edge->nodeBId === $toNodeId)) {
                return EdgeInfo::fromEdge($edge, $fromNodeId, $toNode);
            }
        }
        return ErrorCode::NavigationNoRoute->error(__('No known route to target', 'helm'));
    }

    /**
     * Validate that loaded route edges form one continuous path.
     *
     * @param list<UserEdge> $edges
     */
    public function validateRouteEdges(int $fromNodeId, int $toNodeId, array $edges): bool|WP_Error
    {
        if ($edges === []) {
            return ErrorCode::NavigationNoRoute->error(
                __('Route plan is invalid', 'helm')
            );
        }

        $expectedFrom = $fromNodeId;
        foreach ($edges as $edge) {
            if ($edge->nodeAId === $expectedFrom) {
                $expectedFrom = $edge->nodeBId;
                continue;
            }

            if ($edge->nodeBId === $expectedFrom) {
                $expectedFrom = $edge->nodeAId;
                continue;
            }

            return ErrorCode::NavigationNoRoute->error(
                __('Route plan is invalid', 'helm')
            );
        }

        if ($expectedFrom !== $toNodeId) {
            return ErrorCode::NavigationNoRoute->error(
                __('Route plan does not reach destination', 'helm')
            );
        }

        return true;
    }

    /**
     * Load discovered route edges in submitted order.
     *
     * @param int[] $route
     * @return list<UserEdge>|WP_Error
     */
    public function getRouteEdges(int $userId, array $route): array|WP_Error
    {
        $route = $this->normalizeRouteEdgeIds($route);
        if ($route === []) {
            return ErrorCode::NavigationNoRoute->error(
                __('Route plan is invalid', 'helm')
            );
        }

        $edgesById = [];
        foreach ($this->userEdgeRepository->getMany($userId, $route) as $edge) {
            $edgesById[$edge->edgeId] = $edge;
        }

        $edges = [];
        foreach ($route as $edgeId) {
            if (!isset($edgesById[$edgeId])) {
                return ErrorCode::NavigationNoRoute->error(
                    __('Route plan includes unknown legs', 'helm')
                );
            }

            $edges[] = $edgesById[$edgeId];
        }

        return $edges;
    }

    /**
     * @param mixed[] $route
     * @return int[]
     */
    private function normalizeRouteEdgeIds(array $route): array
    {
        $edgeIds = [];

        foreach ($route as $edgeId) {
            $edgeId = (int) $edgeId;
            if ($edgeId <= 0) {
                return [];
            }

            $edgeIds[] = $edgeId;
        }

        return $edgeIds;
    }

    /**
     * Resolve a route edge into a directional leg from the current node.
     *
     * @param list<UserEdge> $route
     */
    public function getRouteLeg(array $route, int $phaseIndex, int $currentNodeId): RouteLeg|WP_Error
    {
        $edge = $route[$phaseIndex] ?? null;
        if ($edge === null) {
            return ErrorCode::NavigationNoRoute->error(
                __('Route can no longer continue', 'helm')
            );
        }

        if ($currentNodeId === $edge->nodeAId) {
            $toNodeId = $edge->nodeBId;
        } elseif ($currentNodeId === $edge->nodeBId) {
            $toNodeId = $edge->nodeAId;
        } else {
            return ErrorCode::NavigationNoRoute->error(
                __('Route can no longer continue', 'helm')
            );
        }

        $nextEdge = $route[$phaseIndex + 1] ?? null;
        if ($nextEdge !== null && $nextEdge->nodeAId !== $toNodeId && $nextEdge->nodeBId !== $toNodeId) {
            return ErrorCode::NavigationNoRoute->error(
                __('Route can no longer continue', 'helm')
            );
        }

        return new RouteLeg(
            edge: $edge,
            fromNodeId: $currentNodeId,
            toNodeId: $toNodeId,
            nextEdge: $nextEdge,
        );
    }

    /**
     * Scan for routes toward a destination.
     *
     * Uses nav computer to discover waypoints based on skill and efficiency.
     *
     * @param int $fromNodeId Starting node
     * @param int $toNodeId Target node
     * @param float $skill Navigation skill (0.0 - 1.0)
     * @param float $efficiency Navigation efficiency (0.0 - 1.0)
     * @return ScanResult Discovered nodes and edges
     */
    public function scan(
        int $fromNodeId,
        int $toNodeId,
        float $skill,
        float $efficiency,
    ): ScanResult {
        $fromNode = $this->nodeRepository->get($fromNodeId);
        $toNode = $this->nodeRepository->get($toNodeId);

        if ($fromNode === null || $toNode === null) {
            return ScanResult::failure();
        }

        $input = new ScanInput(
            from: $fromNode,
            to: $toNode,
            chance: 1.0,
            skill: $skill,
            efficiency: $efficiency,
        );

        return $this->navComputer->scan($input);
    }

    public function scanNextHop(
        int $fromNodeId,
        int $toNodeId,
        float $skill,
        float $efficiency,
        bool $rollFirstHop,
    ): ScanPhaseResult {
        $fromNode = $this->nodeRepository->get($fromNodeId);
        $toNode = $this->nodeRepository->get($toNodeId);

        if ($fromNode === null || $toNode === null) {
            return ScanPhaseResult::failure();
        }

        return $this->navComputer->scanNextHop(
            new ScanInput(
                from: $fromNode,
                to: $toNode,
                chance: 1.0,
                skill: $skill,
                efficiency: $efficiency,
            ),
            $rollFirstHop,
        );
    }

    /**
     * @return array{probability: float, roll: float, continues: bool}
     */
    public function rollScanContinuation(
        int $fromNodeId,
        int $toNodeId,
        float $skill,
        float $efficiency,
        int $hopIndex,
    ): array {
        $fromNode = $this->nodeRepository->get($fromNodeId);
        $toNode = $this->nodeRepository->get($toNodeId);

        if ($fromNode === null || $toNode === null) {
            return [
                'probability' => 0.0,
                'roll' => 1.0,
                'continues' => false,
            ];
        }

        return $this->navComputer->rollContinuation(
            new ScanInput(
                from: $fromNode,
                to: $toNode,
                chance: 1.0,
                skill: $skill,
                efficiency: $efficiency,
            ),
            $hopIndex,
        );
    }

    /**
     * Get all nodes connected to a given node.
     *
     * Returns nodes that have known edges, regardless of distance.
     *
     * @param int $nodeId The node to query from
     * @return array<array{node: Node, distance: float}> Connected nodes with distances
     */
    public function getConnectedNodes(int $userId, int $nodeId): array
    {
        $edges = $this->userEdgeRepository->fromNode($userId, $nodeId);
        $connected = [];

        foreach ($edges as $edge) {
            $otherNodeId = $edge->nodeAId === $nodeId
                ? $edge->nodeBId
                : $edge->nodeAId;

            $node = $this->getVisibleNode($userId, $otherNodeId);
            if ($node !== null) {
                $connected[] = [
                    'node' => $node,
                    'distance' => $edge->distance,
                ];
            }
        }

        return $connected;
    }

    public function getVisibleNode(int $userId, int $nodeId): ?Node
    {
        return $this->userNodes->get($userId, $nodeId)?->node;
    }

    /**
     * Get a node by ID.
     */
    public function getNode(int $nodeId): ?Node
    {
        return $this->nodeRepository->get($nodeId);
    }

    /**
     * Save a completed route.
     *
     * @param string $discoveredBy Identifier of who discovered the route
     * @param int[] $path Node IDs traversed
     * @param float $totalDistance Total distance traveled
     */
    public function saveRoute(
        string $discoveredBy,
        array $path,
        float $totalDistance,
    ): Route {
        $route = Route::create(
            path: $path,
            totalDistance: $totalDistance,
            discoveredByShipId: $discoveredBy,
            algorithmVersion: NodeGenerator::ALGORITHM_VERSION,
        );

        return $this->routeRepository->save($route);
    }

    /**
     * Calculate straight-line distance between two nodes.
     */
    public function calculateDistance(int $fromNodeId, int $toNodeId): ?float
    {
        $fromNode = $this->nodeRepository->get($fromNodeId);
        $toNode = $this->nodeRepository->get($toNodeId);

        if ($fromNode === null || $toNode === null) {
            return null;
        }

        return sqrt(
            pow($toNode->x - $fromNode->x, 2) +
            pow($toNode->y - $fromNode->y, 2) +
            pow($toNode->z - $fromNode->z, 2)
        );
    }

    /**
     * Get nearby stars with full info, batch loaded.
     *
     * Returns stars within range of a given node, with star info
     * and route status pre-loaded to avoid N+1 queries.
     *
     * @param int $fromNodeId The node to search from
     * @param float $range Maximum distance in light-years
     * @return NearbyStar[] Sorted by distance
     */
    public function getNearbyStars(int $userId, int $fromNodeId, float $range): array
    {
        $fromNode = $this->getVisibleNode($userId, $fromNodeId);
        if ($fromNode === null) {
            return [];
        }

        // 1. Get all nodes within range
        $nearbyNodes = $this->nodeRepository->neighborsOf($fromNode, $range);

        // Filter to system nodes only
        $systemNodes = array_filter($nearbyNodes, fn(Node $n) => $n->isSystem());

        $hidden = array_filter($systemNodes, static fn (Node $node): bool => $node->visibility === NodeVisibility::Hidden);
        if ($hidden !== []) {
            $known = $this->userNodes->getMany($userId, array_column($hidden, 'id'));
            $systemNodes = array_filter(
                $systemNodes,
                static fn (Node $node): bool => $node->visibility === NodeVisibility::Public || isset($known[$node->id])
            );
        }

        if ($systemNodes === []) {
            return [];
        }

        // 2. Batch load star celestials for these nodes
        $nodeIds = array_map(fn(Node $n) => $n->id, $systemNodes);
        $celestials = $this->celestialRepository->findByNodeIds($nodeIds, CelestialType::Star);

        // Build nodeId → contentId (first star) map
        $nodeStarPostIds = [];
        foreach ($celestials as $celestial) {
            // Use the first star found per node
            if (!isset($nodeStarPostIds[$celestial->nodeId])) {
                $nodeStarPostIds[$celestial->nodeId] = $celestial->contentId;
            }
        }

        // 3. Batch load star posts
        $starPostIds = array_values($nodeStarPostIds);
        $starMap = $this->starRepository->findByPostIds($starPostIds);

        // 4. Batch load edges from this node
        $edges = $this->userEdgeRepository->fromNode($userId, $fromNodeId);
        $connectedNodeIds = [];
        foreach ($edges as $edge) {
            $connectedNodeIds[$edge->nodeAId] = true;
            $connectedNodeIds[$edge->nodeBId] = true;
        }

        // 5. Build result with all data
        $results = [];
        foreach ($systemNodes as $node) {
            $starPostId = $nodeStarPostIds[$node->id] ?? null;
            if ($starPostId === null) {
                continue;
            }

            $star = $starMap[$starPostId] ?? null;
            if ($star === null) {
                continue;
            }

            $results[] = new NearbyStar(
                node: $node,
                star: $star,
                distance: $fromNode->distanceTo($node),
                hasRoute: isset($connectedNodeIds[$node->id]),
            );
        }

        // 6. Sort by distance
        usort($results, fn(NearbyStar $a, NearbyStar $b) => $a->distance <=> $b->distance);

        return $results;
    }
}

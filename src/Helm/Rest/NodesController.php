<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Celestials\CelestialService;
use Helm\Celestials\CelestialType;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\Node;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\Navigation\UserNode;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for navigation nodes.
 *
 * GET /helm/v1/nodes              - List nodes with pagination
 * GET /helm/v1/nodes/{id}         - Single node
 * GET /helm/v1/nodes/{id}/stars   - Stars at a node
 */
final class NodesController
{
    public function __construct(
        private readonly UserNodeRepository $nodeRepository,
        private readonly CelestialService $celestialService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Register REST routes.
     */
    public function register(): void
    {
        register_rest_route(
            Provider::REST_NAMESPACE,
            '/nodes',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'index'],
                'permission_callback' => [$this, 'permissions'],
                'args'                => [
                    'type' => [
                        'description' => __('Filter by node type.', 'helm'),
                        'type'        => 'string',
                        'enum'        => ['system', 'waypoint'],
                    ],
                    'visibility' => [
                        'description' => __('Filter by node visibility.', 'helm'),
                        'type'        => 'string',
                        'enum'        => ['public', 'hidden'],
                    ],
                    'include' => [
                        'description' => __('Limit results to specific node IDs.', 'helm'),
                        'type'        => ['array', 'string', 'integer'],
                        'items'       => [
                            'type' => 'integer',
                        ],
                    ],
                    'page' => [
                        'description' => __('Current page of the collection.', 'helm'),
                        'type'        => 'integer',
                        'default'     => 1,
                        'minimum'     => 1,
                    ],
                    'per_page' => [
                        'description' => __('Maximum number of items per page.', 'helm'),
                        'type'        => 'integer',
                        'default'     => 100,
                        'minimum'     => 1,
                        'maximum'     => 500,
                    ],
                ],
            ]
        );

        register_rest_route(
            Provider::REST_NAMESPACE,
            '/nodes/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => [$this, 'permissions'],
                'args'                => [
                    'id' => [
                        'description' => __('Node ID.', 'helm'),
                        'type'        => 'integer',
                        'required'    => true,
                    ],
                ],
            ]
        );

        register_rest_route(
            Provider::REST_NAMESPACE,
            '/nodes/(?P<id>\d+)/stars',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'nodeStars'],
                'permission_callback' => [$this, 'permissions'],
                'args'                => [
                    'id' => [
                        'description' => __('Node ID.', 'helm'),
                        'type'        => 'integer',
                        'required'    => true,
                    ],
                ],
            ]
        );
    }

    /**
     * Permission callback.
     *
     * @return true|WP_Error
     */
    public function permissions()
    {
        if (! is_user_logged_in()) {
            return new WP_Error(
                'rest_not_logged_in',
                __('You must be logged in.', 'helm'),
                ['status' => 401]
            );
        }

        return true;
    }

    /**
     * List nodes.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            return $this->collection($request);
        } catch (RuntimeException $error) {
            return $this->readFailure($request, $error);
        }
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    private function collection(WP_REST_Request $request): WP_REST_Response
    {
        $include = $this->resolveInclude($request->get_param('include'));
        $userId = get_current_user_id();
        $type = $this->resolveType($request->get_param('type'));
        $visibility = match ($request->get_param('visibility')) {
            'public' => NodeVisibility::Public,
            'hidden' => NodeVisibility::Hidden,
            default => null,
        };
        $page = (int) $request->get_param('page');
        $perPage = (int) $request->get_param('per_page');

        if ($request->has_param('include')) {
            $rows = array_values(array_filter(
                $this->nodeRepository->getMany($userId, $include),
                static fn (UserNode $row): bool => ($type === null || $row->node->type === $type)
                    && ($visibility === null || $row->node->visibility === $visibility)
            ));
            $total = count($rows);
            $totalPages = $total > 0 ? 1 : 0;
        } else {
            $result = $this->nodeRepository->paginate($userId, $type, $page, $perPage, $visibility);
            $rows = $result['nodes'];
            $total = $result['total'];
            $totalPages = (int) ceil($total / $perPage);
        }

        $response = new WP_REST_Response([], 200, ['Cache-Control' => 'private, no-store']);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) $totalPages);
        if ($request->get_method() === 'HEAD') {
            return $response;
        }

        $nodes = array_map(static fn (UserNode $row): Node => $row->node, $rows);
        $starsByNode = $this->shouldEmbedStars($request)
            ? $this->celestialService->serializeStarsForNodes(array_map(fn (Node $n) => $n->id, $nodes))
            : [];

        $response->set_data(array_map(
            fn (Node $node) => $this->serializeNode($node, $starsByNode[$node->id] ?? null),
            $nodes
        ));
        return $response;
    }

    /**
     * Get a single node.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function show(WP_REST_Request $request)
    {
        $nodeId = (int) $request->get_param('id');

        $node = $this->visibleNode($request);
        if ($node instanceof WP_Error) {
            return $node;
        }

        $embeddedStars = $this->shouldEmbedStars($request)
            ? $this->celestialService->serializeStarsForNode($nodeId)
            : null;

        return new WP_REST_Response($this->serializeNode($node, $embeddedStars), 200, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Get stars at a node.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function nodeStars(WP_REST_Request $request)
    {
        $nodeId = (int) $request->get_param('id');

        $node = $this->visibleNode($request);
        if ($node instanceof WP_Error) {
            return $node;
        }

        return new WP_REST_Response(
            $this->celestialService->serializeStarsForNode($nodeId),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    private function visibleNode(WP_REST_Request $request): Node|WP_Error
    {
        $nodeId = (int) $request->get_param('id');
        try {
            $node = $this->nodeRepository->get(get_current_user_id(), $nodeId)?->node;
        } catch (RuntimeException $error) {
            return $this->readFailure($request, $error);
        }

        return $node ?? ErrorCode::NodeNotFound->error(
            __('Node not found.', 'helm'),
            ['status' => ErrorCode::NodeNotFound->httpStatus()]
        );
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    private function readFailure(WP_REST_Request $request, RuntimeException $error): WP_Error
    {
        $this->logger->error('Operation {event} failed', [
            'event' => 'navigation.node_read_failed',
            'route' => $request->get_route(),
            'user_id' => get_current_user_id(),
            'node_ids' => $this->resolveInclude($request->get_param('id') ?? $request->get_param('include')),
            'page' => $request->get_param('page'),
            'exception' => $error,
        ]);

        return ErrorCode::NavigationNodeReadFailed->error(
            __('Could not load your navigation nodes.', 'helm'),
            ['status' => ErrorCode::NavigationNodeReadFailed->httpStatus()]
        );
    }

    /**
     * Serialize a node for JSON response.
     *
     * @param list<array<string, mixed>>|null $embeddedStars Serialized star records, or null.
     * @return array<string, mixed>
     */
    private function serializeNode(Node $node, ?array $embeddedStars = null): array
    {
        $embedKey = CelestialType::Star->embedKey();

        $data = [
            'id'         => $node->id,
            'type'       => $this->typeToString($node->type),
            'visibility' => $node->visibility === NodeVisibility::Public ? 'public' : 'hidden',
            'x'          => $node->x,
            'y'          => $node->y,
            'z'          => $node->z,
            'created_at' => $node->createdAt,
            '_links'     => [
                'self' => [
                    ['href' => rest_url(Provider::REST_NAMESPACE . '/nodes/' . $node->id)],
                ],
                $embedKey => [
                    [
                        'href'       => rest_url(Provider::REST_NAMESPACE . '/nodes/' . $node->id . '/stars'),
                        'embeddable' => $embeddedStars === null,
                    ],
                ],
            ],
        ];

        if ($embeddedStars !== null) {
            $data['_embedded'][$embedKey] = $embeddedStars;
        }

        return $data;
    }

    /**
     * Check if the request wants helm:stars embedded.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    private function shouldEmbedStars(WP_REST_Request $request): bool
    {
        $embed = $request->get_param('_embed');
        if ($embed === true) {
            return true;
        }
        if ((! is_string($embed) && ! is_array($embed)) || in_array($embed, ['', '0', []], true)) {
            return false;
        }

        $relations = rest_parse_embed_param($embed);
        return $relations === true || in_array(CelestialType::Star->embedKey(), $relations, true);
    }

    /**
     * Resolve a type string to NodeType enum.
     */
    private function resolveType(?string $type): ?NodeType
    {
        return match ($type) {
            'system'   => NodeType::System,
            'waypoint' => NodeType::Waypoint,
            default    => null,
        };
    }

    /**
     * Resolve include parameter values to unique positive node IDs.
     *
     * @param mixed $include
     * @return int[]
     */
    private function resolveInclude(mixed $include): array
    {
        if (! is_string($include) && ! is_array($include) && ! is_int($include)) {
            return [];
        }

        $ids = [];
        foreach (wp_parse_list($include) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Convert NodeType to string for serialization.
     */
    private function typeToString(NodeType $type): string
    {
        return match ($type) {
            NodeType::System   => 'system',
            NodeType::Waypoint => 'waypoint',
        };
    }
}

<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\Schemas;
use Helm\Celestials\CelestialService;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\NodeVisibility;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

final class ListKnownNodes
{
    public function __construct(
        private readonly UserNodeRepository $nodes,
        private readonly CelestialService $celestials,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $page = ['type' => 'integer', 'minimum' => 1, 'default' => 1];
        $perPage = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20];

        wp_register_ability('helm/list-known-nodes', [
            'label' => __('List my discovered locations', 'helm'),
            'description' => __('List privately discovered waypoints and hidden systems, including locations with no known connection. Public catalog stars are excluded. Discovery times are UTC.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['page' => $page, 'per_page' => $perPage],
                'required' => [],
                'additionalProperties' => false,
            ],
            'output_schema' => Schemas::collection('nodes', [
                'type' => 'object',
                'properties' => [
                    'node_id' => $id,
                    'type' => ['type' => 'string', 'enum' => ['system', 'waypoint']],
                    'label' => ['type' => 'string'],
                    'position' => Schemas::position(),
                    'discovered_at' => ['type' => 'string'],
                ],
                'required' => ['node_id', 'type', 'label', 'position', 'discovered_at'],
            ]),
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this, 'canExecute'],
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

    public function canExecute(): bool
    {
        return is_user_logged_in();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 20);
        $userId = get_current_user_id();
        try {
            $result = $this->nodes->paginate(
                $userId,
                page: $page,
                perPage: $perPage,
                visibility: NodeVisibility::Hidden,
            );
            $systems = [];
            foreach ($result['nodes'] as $known) {
                if ($known->node->isSystem()) {
                    $systems[] = $known->node->id;
                }
            }
            $stars = $this->celestials->serializeStarsForNodes($systems);
        } catch (RuntimeException $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'navigation.node_read_failed',
                'user_id' => $userId,
                'exception' => $error,
            ]);
            return ErrorCode::NavigationNodeReadFailed->error(
                __('Could not load your discovered locations.', 'helm'),
                ['status' => ErrorCode::NavigationNodeReadFailed->httpStatus()]
            );
        }
        $nodes = [];
        foreach ($result['nodes'] as $known) {
            $node = $known->node;
            $nodes[] = [
                'node_id' => $node->id,
                'type' => $node->isSystem() ? 'system' : 'waypoint',
                'label' => $stars[$node->id][0]['title'] ?? ($node->isSystem()
                    ? sprintf(__('System #%d', 'helm'), $node->id)
                    : sprintf(__('Waypoint #%d', 'helm'), $node->id)),
                'position' => ['x' => $node->x, 'y' => $node->y, 'z' => $node->z],
                'discovered_at' => $known->discoveredAt,
            ];
        }
        return [
            'nodes' => $nodes,
            'total' => $result['total'], 'page' => $page,
            'has_more' => $page * $perPage < $result['total'],
        ];
    }
}

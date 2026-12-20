<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Core\ErrorCode;
use Helm\Stars\Contracts\StarSearchRepository;
use Helm\Stars\StarMatch;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

final readonly class SearchStars
{
    public function __construct(
        private StarSearchRepository $stars,
        private LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        wp_register_ability('helm/search-stars', [
            'label' => __('Search visible stars', 'helm'),
            'description' => __('Find visible stars by name or catalog ID at any distance. Exact matches come first. Use node_id with plan-route to check connectivity.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'pattern' => '\S', 'maxLength' => 100],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                ],
                'required' => ['query'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'stars' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'node_id' => ['type' => 'integer'],
                                'catalog_id' => ['type' => 'string'],
                                'name' => ['type' => 'string'],
                            ],
                            'required' => ['node_id', 'catalog_id', 'name'],
                        ],
                    ],
                    'has_more' => ['type' => 'boolean'],
                ],
                'required' => ['stars', 'has_more'],
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => 'is_user_logged_in',
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $limit = (int) ($input['limit'] ?? 20);
        $userId = get_current_user_id();
        try {
            $matches = $this->stars->search($userId, trim($input['query']), $limit + 1);
        } catch (RuntimeException $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'navigation.star_search_failed',
                'user_id' => $userId,
                'exception' => $error,
            ]);
            return ErrorCode::NavigationNodeReadFailed->error(
                __('Could not search visible stars.', 'helm'),
                ['status' => ErrorCode::NavigationNodeReadFailed->httpStatus()]
            );
        }
        return [
            'stars' => array_map(static fn (StarMatch $star): array => [
                'node_id' => $star->nodeId,
                'catalog_id' => $star->catalogId,
                'name' => $star->name,
            ], array_slice($matches, 0, $limit)),
            'has_more' => count($matches) > $limit,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Database\QueryFailure;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Products\Contracts\ProductRepository;
use Psr\Log\LoggerInterface;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for ship systems (loadout).
 *
 * GET /helm/v1/ships/{id}/systems - Ship fitted components
 *
 * Supports ?_embed to inline linked products via the products endpoint.
 */
final class ShipSystemsController
{
    public function __construct(
        private readonly ShipPermissions $permissions,
        private readonly InventoryRepository $inventoryRepository,
        private readonly ProductRepository $productRepository,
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
            '/ships/(?P<id>\d+)/systems',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'index'],
                'permission_callback' => [$this->permissions, 'ship'],
            ]
        );
    }

    /**
     * Get ship systems (fitted components).
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $shipPostId = (int) $request->get_param('id');

        try {
            $systems = $this->inventoryRepository->findFittedByLocation(LocationType::Ship, $shipPostId);
        } catch (QueryFailure $error) {
            $this->logger->error('Failed to read systems for ship {ship_id}', [
                'ship_id' => $shipPostId,
                'exception' => $error,
            ]);
            return ErrorCode::ShipReadFailed->error(
                __('Unable to load your ship. Try again later.', 'helm'),
                ['status' => ErrorCode::ShipReadFailed->httpStatus()]
            );
        }

        // Prime the product cache so embed resolution hits warm cache instead of N queries.
        $embed = $request->get_param('_embed');
        $relations = is_string($embed) || is_array($embed) ? rest_parse_embed_param($embed) : $embed;

        if ($relations === true || (is_array($relations) && in_array(LinkRel::Product->value, $relations, true))) {
            $productIds = array_unique(array_column($systems, 'product_id'));
            $this->productRepository->findByIds($productIds);
        }

        // Add per-item links so WP REST embeds products on each component.
        $items = array_map(static function (array $component): array {
            $component['_links'] = [
                LinkRel::Product->value => [
                    [
                        'href'       => rest_url(Provider::REST_NAMESPACE . '/products/' . $component['product_id']),
                        'embeddable' => true,
                    ],
                ],
            ];

            return $component;
        }, $systems);

        return new WP_REST_Response($items);
    }
}

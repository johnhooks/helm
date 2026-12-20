<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Lib\GameClock;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\LoadoutAccess;
use Helm\ShipLink\Resources\ShipStateResource;
use Helm\ShipLink\ShipConfiguration;
use Helm\ShipLink\ShipFactory;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for ship state.
 *
 * GET   /helm/v1/ships/{id}       - Ship operational state
 * PATCH /helm/v1/ships/{id}       - Patch ship state
 * GET   /helm/v1/ships/{id}/cargo - Ship cargo hold
 * GET or POST /helm/v1/ships/{id}/loadout - Inspect or exchange one fitted system
 *
 * For ship metadata (name, owner, etc.), use /wp/v2/ships/{id}.
 */
final class ShipController
{
    private const PATCHABLE_FIELDS = ['power_mode'];

    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ShipPermissions $permissions,
        private readonly ShipFactory $ships,
        private readonly ShipConfiguration $configuration,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly LoadoutAccess $loadout,
    ) {
    }

    /**
     * Register REST routes.
     */
    public function register(): void
    {
        register_rest_route(
            Provider::REST_NAMESPACE,
            '/ships/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => [$this->permissions, 'ship'],
            ]
        );

        register_rest_route(
            Provider::REST_NAMESPACE,
            '/ships/(?P<id>\d+)',
            [
                'methods'             => 'PATCH',
                'callback'            => [$this, 'patch'],
                'permission_callback' => [$this->permissions, 'ship'],
                'args'                => [
                    'power_mode' => [
                        'type' => 'string',
                        'enum' => PowerMode::slugs(),
                    ],
                ],
            ]
        );

        register_rest_route(
            Provider::REST_NAMESPACE,
            '/ships/(?P<id>\d+)/cargo',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'cargo'],
                'permission_callback' => [$this->permissions, 'ship'],
            ]
        );
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/loadout', [
            'methods' => ['GET', 'POST'], 'callback' => [$this, 'loadout'], 'permission_callback' => [$this->permissions, 'ship'],
        ]);
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/cargo-items', [
            'methods' => 'GET', 'callback' => [$this, 'cargoItems'], 'permission_callback' => [$this->permissions, 'ship'],
        ]);
    }

    /**
     * Get ship state.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $shipPostId = (int) $request->get_param('id');
        try {
            $ship = $this->ships->build($shipPostId);
            return $this->shipResponse($ship->getState());
        } catch (HelmException $error) {
            return $error->toRestError();
        }
    }

    /**
     * Patch ship state.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function patch(WP_REST_Request $request)
    {
        $body = $request->get_json_params() ?? [];

        $unknown = array_diff(array_keys($body), self::PATCHABLE_FIELDS);

        if ($unknown !== []) {
            return new WP_Error(
                'rest_invalid_param',
                /* translators: %s: comma-separated list of unknown property names */
                sprintf(__('Unknown property: %s', 'helm'), implode(', ', $unknown)),
                ['status' => 400]
            );
        }

        $updates = array_intersect_key($body, array_flip(self::PATCHABLE_FIELDS));

        if ($updates === []) {
            return new WP_Error(
                'rest_missing_callback_param',
                __('No properties to patch.', 'helm'),
                ['status' => 400]
            );
        }

        $shipPostId = (int) $request->get_param('id');
        $mode = PowerMode::fromSlug((string) $updates['power_mode']);
        if ($mode === null) {
            return ErrorCode::ShipInvalidPowerMode->error(
                __('Invalid power mode.', 'helm'),
                ['status' => ErrorCode::ShipInvalidPowerMode->httpStatus()]
            );
        }

        try {
            $state = $this->configuration->setPowerMode($shipPostId, $mode);
            return $this->shipResponse($state);
        } catch (HelmException $exception) {
            return $exception->toRestError();
        }
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function loadout(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_url_params()['id'];
        if ($request->get_method() === 'POST') {
            $body = $request->get_json_params();
            $item = $body['inventory_id'] ?? null;
            if (
                !is_string($body['slot'] ?? null) || !is_string($body['revision'] ?? null)
                || !is_int($item) || $item <= 0
                || array_diff_key($body, array_flip(['slot', 'revision', 'inventory_id'])) !== []
            ) {
                return new WP_Error('rest_invalid_param', __('Invalid swap request.', 'helm'), ['status' => 400]);
            }
            $snapshot = $this->loadout->swap($id, $body['revision'], $body['slot'], $item);
        } else {
            $snapshot = $this->loadout->read($id);
        }

        return $snapshot instanceof WP_Error
            ? $snapshot
            : new WP_REST_Response($snapshot->toArray(), 200, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Get ship cargo.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function cargo(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $shipPostId = (int) $request->get_param('id');
        try {
            $ship = $this->ships->build($shipPostId);
        } catch (HelmException $error) {
            return $error->toRestError();
        }

        return new WP_REST_Response($ship->cargo()->all());
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function cargoItems(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        try {
            $ship = $this->ships->build($id);
        } catch (HelmException $error) {
            return $error->toRestError();
        }

        $cargo = $this->inventory->findAllCargoAtLocation($ship->getOwnerId(), LocationType::Ship, $id);
        $products = $this->products->findByIds(array_map(static fn (Item $item): int => $item->product_id, $cargo));
        $items = [];
        foreach ($cargo as $item) {
            $product = $products[$item->product_id] ?? null;
            $items[] = ['inventory_id' => $item->id, 'label' => $product->label ?? __('Unknown cargo', 'helm'), 'quantity' => $item->quantity, 'life' => $item->life];
        }
        $response = new WP_REST_Response($items);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    private function shipResponse(ShipState $state): WP_REST_Response
    {
        $path = Provider::REST_NAMESPACE . '/ships/' . $state->ship_post_id;
        $response = new WP_REST_Response([
            ...(new ShipStateResource($state))->resolve(),
            'clock' => $this->gameClock->sample()->toArray(),
        ]);
        $response->add_link('self', rest_url($path));
        $response->add_link(LinkRel::Systems->value, rest_url($path . '/systems'), ['embeddable' => true]);

        return $response;
    }
}

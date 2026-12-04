<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Products\Contracts\ProductRepository;
use Helm\Lib\Date;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\Database\Transaction;
use Helm\Events\Contracts\EventDispatcher;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Resources\ShipStateResource;
use Helm\ShipLink\Ship;
use Helm\ShipLink\ShipFactory;
use Helm\Ships\ShipPost;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for ship state.
 *
 * GET   /helm/v1/ships/{id}       - Ship operational state
 * PATCH /helm/v1/ships/{id}       - Patch ship state
 * GET   /helm/v1/ships/{id}/cargo - Ship cargo hold
 *
 * For ship metadata (name, owner, etc.), use /wp/v2/ships/{id}.
 */
final class ShipController
{
    private const NAMESPACE = 'helm/v1';
    private const PATCHABLE_FIELDS = ['power_mode'];

    public function __construct(
        private readonly ShipFactory $shipFactory,
        private readonly ShipStateRepository $stateRepository,
        private readonly EventDispatcher $events,
        private readonly ActionRepository $actions,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Register REST routes.
     */
    public function register(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/ships/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => [$this, 'permissions'],
            ]
        );

        register_rest_route(
            self::NAMESPACE,
            '/ships/(?P<id>\d+)',
            [
                'methods'             => 'PATCH',
                'callback'            => [$this, 'patch'],
                'permission_callback' => [$this, 'permissions'],
                'args'                => [
                    'power_mode' => [
                        'type' => 'string',
                        'enum' => PowerMode::slugs(),
                    ],
                ],
            ]
        );

        register_rest_route(
            self::NAMESPACE,
            '/ships/(?P<id>\d+)/cargo',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'cargo'],
                'permission_callback' => [$this, 'permissions'],
            ]
        );
        register_rest_route(self::NAMESPACE, '/ships/(?P<id>\d+)/cargo-items', [
            'methods' => 'GET', 'callback' => [$this, 'cargoItems'], 'permission_callback' => [$this, 'permissions'],
        ]);
    }

    /**
     * Permission callback.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return true|WP_Error
     */
    public function permissions(WP_REST_Request $request)
    {
        if (! is_user_logged_in()) {
            return new WP_Error(
                'rest_not_logged_in',
                __('You must be logged in.', 'helm'),
                ['status' => 401]
            );
        }

        $ship = ShipPost::fromId((int) $request->get_param('id'));

        if ($ship === null) {
            return ErrorCode::ShipNotFound->error(
                __('Ship not found.', 'helm'),
                ['status' => ErrorCode::ShipNotFound->httpStatus()]
            );
        }

        if ($ship->ownerId() !== get_current_user_id()) {
            return new WP_Error(
                'rest_forbidden',
                __('You do not own this ship.', 'helm'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Get ship state.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function show(WP_REST_Request $request)
    {
        $shipPostId = (int) $request->get_param('id');
        $ship = $this->shipFactory->build($shipPostId);

        $response = new WP_REST_Response($this->serializeShip($ship));

        $response->add_link('self', rest_url(self::NAMESPACE . '/ships/' . $shipPostId));
        $response->add_link(LinkRel::Systems->value, rest_url(self::NAMESPACE . '/ships/' . $shipPostId . '/systems'), ['embeddable' => true]);

        return $response;
    }

    /**
     * Patch ship state.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function patch(WP_REST_Request $request)
    {
        $body = $request->get_json_params();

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
        $state = $this->stateRepository->find($shipPostId);

        if ($state === null) {
            return ErrorCode::ShipNotFound->error(
                __('Ship not found.', 'helm'),
                ['status' => ErrorCode::ShipNotFound->httpStatus()]
            );
        }

        if (array_key_exists('power_mode', $updates)) {
            $mode = PowerMode::fromSlug((string) $updates['power_mode']);

            if ($mode === null) {
                return ErrorCode::ShipInvalidPowerMode->error(
                    __('Invalid power mode.', 'helm'),
                    ['status' => ErrorCode::ShipInvalidPowerMode->httpStatus()]
                );
            }

            $action = $state->current_action_id === null ? null : $this->actions->find($state->current_action_id);
            if ($mode !== $state->power_mode && $action !== null && !$action->status->isFinalState() && $action->deferred_until !== null && $action->deferred_until <= Date::now()) {
                return ErrorCode::ActionInProgress->error(__('Wait for the pending action update before changing power mode.', 'helm'), ['status' => 409]);
            }
            $ship = $this->shipFactory->build($shipPostId);
            $power = $ship->power()->getCurrentPower();
            $ship->getState()->power_mode = $mode;
            $ship->getState()->power_full_at = null;
            $state->power_mode = $mode;
            $state->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption($state->power_max - $power);
        }

        Transaction::run(function () use ($state): void {
            $this->stateRepository->update($state);
            $this->events->dispatch(new ShipStateUpdated($state));
        });

        return $this->show($request);
    }

    /**
     * Get ship cargo.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function cargo(WP_REST_Request $request): WP_REST_Response
    {
        $shipPostId = (int) $request->get_param('id');
        $ship = $this->shipFactory->build($shipPostId);

        return new WP_REST_Response($ship->cargo()->all());
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function cargoItems(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        $owner = ShipPost::fromId($id);
        if ($owner === null) {
            return ErrorCode::ShipNotFound->error(__('Ship not found.', 'helm'));
        }
        $cargo = $this->inventory->findAllCargoAtLocation($owner->ownerId(), LocationType::Ship, $id);
        $products = $this->products->findByIds(array_map(static fn (Item $item): int => $item->product_id, $cargo));
        $items = [];
        foreach ($cargo as $item) {
            $product = $products[$item->product_id] ?? null;
            $items[] = ['inventory_id' => $item->id, 'label' => $product?->label ?? __('Unknown cargo', 'helm'), 'quantity' => $item->quantity, 'life' => $item->life];
        }
        $response = new WP_REST_Response($items);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    /**
     * Serialize ship state for JSON response.
     *
     * @return array<string, mixed>
     */
    private function serializeShip(Ship $ship): array
    {
        return (new ShipStateResource($ship->getState()))->resolve();
    }
}

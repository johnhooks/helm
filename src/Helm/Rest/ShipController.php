<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Database\LockUnavailableException;
use Helm\Database\Transaction;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Exceptions\HelmException;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Lib\Date;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\Actions\Jump\DriveWatch;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Refit;
use Helm\ShipLink\Resources\ShipStateResource;
use Helm\ShipLink\Ship;
use Helm\ShipLink\ShipFactory;
use Helm\Ships\ShipPost;
use RuntimeException;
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
        private readonly ShipPermissions $permissions,
        private readonly ShipFactory $shipFactory,
        private readonly ShipStateRepository $stateRepository,
        private readonly EventDispatcher $events,
        private readonly ActionRepository $actions,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly Refit $refit,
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
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/observations', [
            'methods' => 'GET', 'callback' => [$this, 'observations'], 'permission_callback' => [$this->permissions, 'ship'],
        ]);
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/loadout', [
            'methods' => ['GET', 'POST'], 'callback' => [$this, 'loadout'], 'permission_callback' => [$this->permissions, 'ship'],
        ]);
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/cargo-items', [
            'methods' => 'GET', 'callback' => [$this, 'cargoItems'], 'permission_callback' => [$this->permissions, 'ship'],
        ]);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function observations(WP_REST_Request $request): WP_REST_Response
    {
        $history = DriveWatch::history(get_current_user_id(), (int) $request->get_param('id'));
        return new WP_REST_Response($history, 200, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Get ship state.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function show(WP_REST_Request $request): WP_REST_Response
    {
        $shipPostId = (int) $request->get_param('id');
        $ship = $this->shipFactory->build($shipPostId);

        $response = new WP_REST_Response($this->serializeShip($ship));

        $response->add_link('self', rest_url(Provider::REST_NAMESPACE . '/ships/' . $shipPostId));
        $response->add_link(LinkRel::Systems->value, rest_url(Provider::REST_NAMESPACE . '/ships/' . $shipPostId . '/systems'), ['embeddable' => true]);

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
        $mode = PowerMode::fromSlug((string) $updates['power_mode']);
        if ($mode === null) {
            return ErrorCode::ShipInvalidPowerMode->error(
                __('Invalid power mode.', 'helm'),
                ['status' => ErrorCode::ShipInvalidPowerMode->httpStatus()]
            );
        }

        try {
            $error = Transaction::run(function () use ($shipPostId, $mode): ?WP_Error {
                // Read charge and regen under the same lock as a core exchange.
                $this->stateRepository->lockForUpdate($shipPostId);
                $state = $this->stateRepository->find($shipPostId);
                if ($state === null) {
                    return ErrorCode::ShipNotFound->error(
                        __('Ship not found.', 'helm'),
                        ['status' => ErrorCode::ShipNotFound->httpStatus()]
                    );
                }
                $action = $state->current_action_id === null ? null : $this->actions->find($state->current_action_id);
                if ($mode !== $state->power_mode && $action !== null && !$action->status->isFinalState() && $action->deferred_until !== null && $action->deferred_until <= Date::now()) {
                    return ErrorCode::ActionInProgress->error(__('Wait for the pending action update before changing power mode.', 'helm'), ['status' => 409]);
                }
                $ship = $this->shipFactory->build($shipPostId);
                $now = Date::now();
                $power = $ship->power()->getCurrentPower($now);
                $ship->getState()->power_mode = $mode;
                $state->power_mode = $mode;
                $state->power_full_at = $ship->power()->calculatePowerFullAtForLevel($power, $now);
                if (!$this->stateRepository->update($state)) {
                    throw new RuntimeException('Failed to update power mode.');
                }
                $this->events->dispatch(new ShipStateUpdated($state));
                return null;
            });
            if ($error !== null) {
                return $error;
            }
        } catch (LockUnavailableException $error) {
            return ErrorCode::ActionInProgress->error(
                __('Ship busy. Try again.', 'helm'),
                ['status' => ErrorCode::ActionInProgress->httpStatus()]
            );
        } catch (RuntimeException $error) {
            return ErrorCode::ShipUpdateFailed->error(
                __('Unable to update power mode. Refresh to try again.', 'helm'),
                ['status' => ErrorCode::ShipUpdateFailed->httpStatus()]
            );
        }

        return $this->show($request);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function loadout(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_url_params()['id'];
        $owner = get_current_user_id();
        try {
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
                $snapshot = $this->refit->swap($id, $owner, $body['revision'], $body['slot'], $item);
            } else {
                $snapshot = Transaction::run(fn () => $this->refit->read($id, $owner));
            }
            return new WP_REST_Response($snapshot->toArray(), 200, ['Cache-Control' => 'private, no-store']);
        } catch (HelmException $exception) {
            $error = $exception->toWpError();
            $error->add_data(['status' => $exception->errorCode->httpStatus()]);
            return $error;
        } catch (LockUnavailableException $error) {
            return ErrorCode::LoadoutBusy->error(
                __('Ship is busy. Refresh to try again.', 'helm'),
                ['status' => ErrorCode::LoadoutBusy->httpStatus()]
            );
        } catch (RuntimeException $error) {
            return ErrorCode::LoadoutUnavailable->error(
                __('Unable to verify ship loadout. Refresh to try again.', 'helm'),
                ['status' => ErrorCode::LoadoutUnavailable->httpStatus()]
            );
        }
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
            $items[] = ['inventory_id' => $item->id, 'label' => $product->label ?? __('Unknown cargo', 'helm'), 'quantity' => $item->quantity, 'life' => $item->life];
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

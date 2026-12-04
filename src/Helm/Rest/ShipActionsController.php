<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\ShipLink\Actions\SystemScan\Preview as SystemScanPreview;
use Psr\Log\LoggerInterface;
use Helm\Core\ErrorCode;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionCancellation;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\ScanRoute\Preview;
use Helm\ShipLink\ShipFactory;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use Helm\Ships\ShipPost;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for ship actions.
 *
 * GET    /helm/v1/actions/{actionId}
 * GET    /helm/v1/ships/{id}/actions
 * POST   /helm/v1/ships/{id}/actions
 * GET    /helm/v1/ships/{id}/actions/{actionId}
 */
final class ShipActionsController
{
    private const NAMESPACE = 'helm/v1';
    private const ROUTE     = '/ships/(?P<id>\d+)/actions';

    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly ActionCancellation $cancellation,
        private readonly ActionRepository $actionRepository,
        private readonly LoggerInterface $logger,
        private readonly ShipFactory $ships,
        private readonly Preview $scanPreview,
        private readonly SystemScanPreview $systemScanPreview,
        private readonly ShipStateRepository $states,
        private readonly LoadoutFactory $loadouts,
    ) {
    }

    /**
     * Register REST routes.
     */
    public function register(): void
    {
        register_rest_route(self::NAMESPACE, self::ROUTE . '/scan-preview', [
            'methods' => 'GET',
            'callback' => [$this, 'previewScan'],
            'permission_callback' => [$this, 'permissions'],
            'args' => [
                'source_node_id' => ['type' => 'integer', 'minimum' => 1],
                'target_node_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'intensity' => ['type' => 'string', 'enum' => ['economy', 'normal', 'fast'], 'default' => 'normal'],
            ],
        ]);
        register_rest_route(self::NAMESPACE, self::ROUTE . '/system-scan-preview', [
            'methods' => 'GET',
            'callback' => [$this, 'previewSystemScan'],
            'permission_callback' => [$this, 'permissions'],
            'args' => [
                'node_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'focus' => ['type' => 'string', 'enum' => ['survey', 'resources', 'salvage'], 'default' => 'survey'],
            ],
        ]);
        register_rest_route(self::NAMESPACE, '/actions/(?P<actionId>\d+)/cancel', [
            'methods' => 'POST',
            'callback' => [$this, 'cancel'],
            'permission_callback' => [$this, 'actionPermissions'],
        ]);
        register_rest_route(
            self::NAMESPACE,
            self::ROUTE,
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [$this, 'index'],
                    'permission_callback' => [$this, 'permissions'],
                    'args'                => [
                        'per_page' => [
                            'required'          => false,
                            'type'              => 'integer',
                            'default'           => 20,
                            'minimum'           => 1,
                            'maximum'           => 100,
                            'sanitize_callback' => 'absint',
                        ],
                        'before'   => [
                            'required'          => false,
                            'type'              => 'integer',
                            'minimum'           => 1,
                            'sanitize_callback' => 'absint',
                        ],
                    ],
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [$this, 'create'],
                    'permission_callback' => [$this, 'permissions'],
                    'args'                => [
                        'type'   => [
                            'required'          => true,
                            'type'              => 'string',
                            'validate_callback' => static function ($value): bool {
                                return ActionType::tryFrom($value) !== null;
                            },
                        ],
                        'params' => [
                            'required' => false,
                            'type'     => 'object',
                            'default'  => [],
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            self::NAMESPACE,
            self::ROUTE . '/(?P<actionId>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => [$this, 'permissions'],
            ]
        );

        register_rest_route(
            self::NAMESPACE,
            '/actions/(?P<actionId>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'showById'],
                'permission_callback' => [$this, 'actionPermissions'],
            ]
        );
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function previewSystemScan(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        $post = ShipPost::fromId($id);
        $state = $this->states->find($id);
        if ($post === null || $state === null) {
            return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
        }
        try {
            $ship = $this->ships->buildFromParts($post, $state, $this->loadouts->build($id));
            $response = new WP_REST_Response($this->systemScanPreview->forShip($ship, [
                'node_id' => $request->get_param('node_id'), 'focus' => $request->get_param('focus'),
            ]));
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        } catch (ActionException $exception) {
            $error = $exception->toWpError();
            $error->add_data(['status' => $exception->errorCode->httpStatus()]);
            return $error;
        }
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function previewScan(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = ['target_node_id' => $request->get_param('target_node_id'), 'intensity' => $request->get_param('intensity')];
        if ($request->has_param('source_node_id')) {
            $params['source_node_id'] = $request->get_param('source_node_id');
        }
        try {
            $id = (int) $request->get_param('id');
            $post = ShipPost::fromId($id);
            $state = $this->states->find($id);
            if ($post === null || $state === null) {
                return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
            }
            // Read existing parts instead of build(), which may create missing state.
            $ship = $this->ships->buildFromParts($post, $state, $this->loadouts->build($id));
            $preview = $this->scanPreview->forecast($ship, $params);
            $response = new WP_REST_Response($preview);
            $response->header('Cache-Control', 'no-store');
            return $response;
        } catch (ActionException $error) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        }
    }

    /**
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function cancel(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $action = $this->cancellation->cancel((int) $request->get_param('actionId'));
            return new WP_REST_Response((new ActionResource($action))->resolve());
        } catch (ActionException $exception) {
            $error = $exception->toWpError();
            $error->add_data(['status' => $exception->errorCode->httpStatus()]);
            return $error;
        }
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
     * Permission callback for action-by-ID routes.
     *
     * Looks up the action, then checks ownership via its ship.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return true|WP_Error
     */
    public function actionPermissions(WP_REST_Request $request)
    {
        if (! is_user_logged_in()) {
            return new WP_Error(
                'rest_not_logged_in',
                __('You must be logged in.', 'helm'),
                ['status' => 401]
            );
        }

        $action = $this->actionRepository->find((int) $request->get_param('actionId'));

        if ($action === null) {
            return new WP_Error(
                'helm.action.not_found',
                __('Action not found.', 'helm'),
                ['status' => 404]
            );
        }

        $ship = ShipPost::fromId($action->ship_post_id);

        if ($ship === null || $ship->ownerId() !== get_current_user_id()) {
            return new WP_Error(
                'rest_forbidden',
                __('You do not own this ship.', 'helm'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * List ship actions (newest first) with cursor-based pagination.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $shipPostId = (int) $request->get_param('id');
        $perPage    = (int) $request->get_param('per_page');
        $before     = $request->get_param('before');

        $result = $this->actionRepository->findForShipPaginated(
            $shipPostId,
            $perPage,
            $before !== null ? (int) $before : null
        );

        $data = array_map(
            fn(Action $action) => (new ActionResource($action))->resolve(),
            $result['actions']
        );

        $response = new WP_REST_Response($data);

        if ($result['has_more'] && count($result['actions']) > 0) {
            $lastAction = end($result['actions']);
            $nextUrl    = rest_url(sprintf('helm/v1/ships/%d/actions', $shipPostId));
            $nextUrl    = add_query_arg([
                'per_page' => $perPage,
                'before'   => $lastAction->id,
            ], $nextUrl);
            $response->link_header('next', $nextUrl);
        }

        return $response;
    }

    /**
     * Create a ship action.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function create(WP_REST_Request $request)
    {
        $shipPostId = (int) $request->get_param('id');
        $type       = ActionType::from($request->get_param('type'));
        $params     = $request->get_param('params') ?? [];

        try {
            $action = $this->actionFactory->create($shipPostId, $type, $params);
        } catch (ActionException $e) {
            $this->logger->warning('Operation {event} failed', [
                'event' => 'rest.action_rejected',
                'ship_id' => $shipPostId,
                'action_type' => $type->value,
                'reason' => $e->getMessage(),
            ]);
            $error  = $e->toWpError();
            $error->add_data(['status' => $e->errorCode->httpStatus()]);

            return $error;
        }

        return new WP_REST_Response((new ActionResource($action))->resolve(), 201);
    }

    /**
     * Get a specific action by ID.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function show(WP_REST_Request $request)
    {
        $shipPostId = (int) $request->get_param('id');
        $actionId   = (int) $request->get_param('actionId');

        $action = $this->actionRepository->find($actionId);

        if ($action === null || $action->ship_post_id !== $shipPostId) {
            return new WP_Error(
                'helm.action.not_found',
                __('Action not found.', 'helm'),
                ['status' => 404]
            );
        }

        return new WP_REST_Response((new ActionResource($action))->resolve());
    }

    /**
     * Get an action by ID (without ship context).
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response
     */
    public function showById(WP_REST_Request $request): WP_REST_Response
    {
        $action = $this->actionRepository->find((int) $request->get_param('actionId'));

        return new WP_REST_Response((new ActionResource($action))->resolve());
    }
}

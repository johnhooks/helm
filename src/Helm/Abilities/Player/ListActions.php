<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\Schemas;
use Helm\Core\ErrorCode;
use Helm\Rest\ShipActionsController;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use WP_Error;
use WP_REST_Request;

/** Read retained ship activity using the existing action-history cursor. */
final class ListActions
{
    public function __construct(
        private readonly ActionRepository $actions,
        private readonly ShipActionsController $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        wp_register_ability('helm/list-actions', [
            'label' => __('Read my ship activity', 'helm'),
            'description' => __('Read retained actions for an owned ship, newest ID first. Jump params and results describe its travel history; only fulfilled jumps establish completed travel. Pending actions describe intent, not arrival. Follow next_before while has_more is true. Pruned history is not a permanent visit log. Does not process actions or expose private runtime state.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'ship_id' => $id,
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                    'before' => $id,
                ],
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'actions' => ['type' => 'array', 'items' => Schemas::action()],
                    'has_more' => ['type' => 'boolean'],
                    'next_before' => ['type' => ['integer', 'null']],
                ],
                'required' => ['actions', 'has_more', 'next_before'],
                'additionalProperties' => false,
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this, 'canExecute'],
            'meta' => [
                'show_in_rest' => true, 'public' => true, 'mcp' => ['public' => true],
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /** @param array<string, mixed> $input */
    public function canExecute(array $input): bool|WP_Error
    {
        if (!isset($input['ship_id'])) {
            return ErrorCode::InputShipIdRequired->error(__('ship_id is required. Use helm/list-ships to find your ship ID.', 'helm'));
        }
        /** @var WP_REST_Request<array<string, mixed>> $request */
        $request = new WP_REST_Request();
        $request->set_param('id', $input['ship_id']);
        return $this->permissions->permissions($request);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function execute(array $input): array
    {
        $page = $this->actions->findForShipPaginated(
            (int) $input['ship_id'],
            (int) ($input['per_page'] ?? 20),
            isset($input['before']) ? (int) $input['before'] : null,
        );
        $last = $page['actions'] === [] ? null : $page['actions'][count($page['actions']) - 1];
        return [
            'actions' => array_map(static fn (Action $action): array => (new ActionResource($action))->resolve(), $page['actions']),
            'has_more' => $page['has_more'],
            'next_before' => $page['has_more'] ? $last?->id : null,
        ];
    }
}

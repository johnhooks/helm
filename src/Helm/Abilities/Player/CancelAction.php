<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Lib\GameClock;
use Helm\Abilities\Support\Schemas;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\ActionCancellation;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Resources\ActionResource;
use WP_Error;

final class CancelAction
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ActionCancellation $cancellation,
        private readonly PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $action = Schemas::action();

        wp_register_ability('helm/cancel-action', [
            'label' => __('Cancel my action', 'helm'),
            'description' => __('Stop an active route scan, system scan, mining or salvage operation immediately, preserving discoveries, recovered cargo and spent power. Mining and salvage do not refund the prepaid unfinished cycle. System scans also retain committed study work. No additional cycle runs. Finished actions are returned unchanged. If a worker owns the action, retry after its update. Jump cancellation is not supported yet.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['action_id' => $id],
                'required' => ['action_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => $action,
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'action'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => false,
                    'destructive' => true,
                    'idempotent' => true,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        try {
            return (new ActionResource($this->cancellation->cancel((int) $input['action_id']), $this->gameClock->sample()))->resolve();
        } catch (ActionException $exception) {
            $error = $exception->toWpError();
            $error->add_data(['status' => $exception->errorCode->httpStatus()]);
            return $error;
        }
    }
}

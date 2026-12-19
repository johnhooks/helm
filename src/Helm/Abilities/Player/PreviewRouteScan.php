<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\PlayerPermissions;
use Helm\Core\ErrorCode;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Actions\ScanRoute\Params;
use Helm\ShipLink\Actions\ScanRoute\Preview;
use Helm\ShipLink\ShipFactory;
use WP_Error;

final readonly class PreviewRouteScan
{
    public function __construct(
        private PlayerPermissions $permissions,
        private ShipFactory $ships,
        private Preview $preview,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $point = ['hours', 'power', 'chance', 'draw'];
        $properties = [
            'distance_ly' => ['type' => 'number'],
            'retained_work' => ['type' => 'number'],
            'work_per_hour' => ['type' => 'number'],
            'initial_power' => ['type' => 'number'],
            'maximum_power' => ['type' => 'number'],
            'initial_draw' => ['type' => 'number'],
            'recharge_per_hour' => ['type' => 'number'],
            'stop_after_seconds' => ['type' => ['integer', 'null']],
            'points' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => array_fill_keys($point, ['type' => 'number']),
                    'required' => $point,
                ],
            ],
        ];
        wp_register_ability('helm/preview-route-scan', [
            'label' => __('Preview a route scan', 'helm'),
            'description' => __('Forecast a scan without starting it. Points give elapsed hours, power in MJ, draw in MJ/hour and cumulative chance of a discovery from 0 to 1. A null stop time means power lasts through the 12-hour forecast.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'ship_id' => $id,
                    'target_node_id' => $id,
                    'source_node_id' => $id,
                    'intensity' => ['type' => 'string', 'enum' => ['economy', 'normal', 'fast'], 'default' => 'normal'],
                ],
                'required' => ['ship_id', 'target_node_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => $properties,
                'required' => array_keys($properties),
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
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
        $ship = $this->ships->existing((int) $input['ship_id']);
        if ($ship === null) {
            return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
        }
        try {
            return $this->preview->forecast($ship, Params::fromArray($input)->toArray());
        } catch (ActionException $error) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        }
    }
}

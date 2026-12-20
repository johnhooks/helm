<?php

declare(strict_types=1);

namespace Helm\Abilities\Support;

/** Shared schemas used by multiple abilities. */
final class Schemas
{
    /**
     * @return array<string, mixed>
     */
    public static function jumpInput(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        return [
            'type' => 'object',
            'properties' => [
                'ship_id' => $id,
                'target_node_id' => $id,
                'from_node_id' => $id,
                'route' => ['type' => 'array', 'items' => $id, 'minItems' => 1, 'maxItems' => 500],
            ],
            'required' => ['ship_id', 'target_node_id', 'from_node_id', 'route'],
            'additionalProperties' => false,
        ];
    }

    /** @return array<string, mixed> */
    public static function routeScanInput(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        return [
            'type' => 'object',
            'properties' => [
                'ship_id' => $id,
                'target_node_id' => $id,
                'source_node_id' => $id,
                'intensity' => ['type' => 'string', 'enum' => ['economy', 'normal', 'fast'], 'default' => 'normal'],
            ],
            'required' => ['ship_id', 'target_node_id'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function collection(string $key, array $item): array
    {
        return [
            'type' => 'object',
            'properties' => [
                $key => ['type' => 'array', 'items' => $item],
                'total' => ['type' => 'integer'], 'page' => ['type' => 'integer'],
                'has_more' => ['type' => 'boolean'],
            ],
            'required' => [$key, 'total', 'page', 'has_more'],
        ];
    }

    /** Navigation coordinates, using the same distance scale as route edges.
     * @return array<string, mixed>
     */
    public static function position(bool $nullable = false): array
    {
        return [
            'type' => $nullable ? ['object', 'null'] : 'object',
            'description' => 'Navigation graph coordinates for route geometry, not catalog distance-from-Sol metadata.',
            'properties' => ['x' => ['type' => 'number'], 'y' => ['type' => 'number'], 'z' => ['type' => 'number']],
            'required' => ['x', 'y', 'z'],
            'additionalProperties' => false,
        ];
    }

    /** @return array<string, mixed> */
    public static function loadout(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $stats = [
            'speed_ly_per_day', 'jump_range_ly', 'recharge_per_hour', 'sensor_range_ly',
            'accuracy_percent', 'nav_skill_percent', 'nav_efficiency_percent',
            'shield_capacity', 'shield_regen_per_hour', 'cargo_capacity',
        ];
        $readings = [
            'type' => 'object',
            'properties' => array_fill_keys($stats, ['type' => 'number']),
            'required' => $stats,
        ];
        $fields = [
            'slot' => ['type' => 'string'],
            'inventory_id' => $id,
            'product_id' => $id,
            'label' => ['type' => 'string'],
            'life' => ['type' => ['integer', 'null']],
            'condition' => ['type' => 'number'],
            'footprint' => ['type' => 'number'],
        ];
        $part = ['type' => 'object', 'properties' => $fields, 'required' => array_keys($fields)];
        $spare = $part;
        $spare['properties']['delta'] = $readings;
        $spare['required'][] = 'delta';
        $properties = [
            'ship_id' => $id,
            'revision' => ['type' => 'string'],
            'power_mode' => ['type' => 'string'],
            'current_action_id' => ['type' => ['integer', 'null']],
            'fitted' => ['type' => 'array', 'items' => $part],
            'spares' => ['type' => 'array', 'items' => $spare],
            'readings' => $readings,
        ];
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /** @return array<string, mixed> */
    public static function systemExploration(): array
    {
        $scan = [
            'type' => 'object',
            'properties' => [
                'continuous' => ['type' => 'boolean'], 'cycle_seconds' => ['type' => 'integer'],
                'work_per_hour' => ['type' => 'number'], 'power_per_hour' => ['type' => 'number'],
                'endurance_seconds' => ['type' => 'integer', 'description' => 'Estimated time to battery depletion at the current settings.'],
                'sustained' => ['type' => 'boolean', 'description' => 'The core regulates System Scan output to stay within recharge at any search depth.'],
                'resource_rate' => ['type' => 'number'], 'salvage_rate' => ['type' => 'number'],
                'retained_work' => ['type' => 'number'],
                'resource_work' => ['type' => 'number'],
                'salvage_work' => ['type' => 'number'],
                'initial_power' => ['type' => 'number'],
                'maximum_power' => ['type' => 'number'],
                'recharge_per_hour' => ['type' => 'number'],
            ],
            'required' => ['continuous', 'cycle_seconds', 'work_per_hour', 'power_per_hour'],
            'additionalProperties' => false,
        ];
        return [
            'type' => 'object',
            'properties' => [
                'node_id' => ['type' => 'integer'], 'current_node_id' => ['type' => ['integer', 'null']],
                'survey_complete' => ['type' => 'boolean'],
                'discoveries' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'key' => ['type' => 'string'],
                            'kind' => ['type' => 'string', 'enum' => ['planet', 'belt', 'deposit', 'wreck']],
                            'label' => ['type' => 'string'],
                            'details' => [
                                'type' => 'object',
                                'description' => 'Private observations. These can be stale even in the current system.',
                                'properties' => [
                                    'initial_units' => ['type' => 'integer', 'description' => 'Original deposit size.'],
                                    'last_observed_units' => ['type' => 'integer', 'description' => 'Reserve after the pilot’s last mining cycle. Use remaining_units if absent.'],
                                    'remaining_units' => ['type' => 'integer', 'description' => 'Observed at discovery.'],
                                ],
                            ],
                            'discovered_at' => ['type' => 'string'],
                            'last_observed_at' => ['type' => 'string', 'description' => 'UTC time of discovery or latest mining or salvage observation.'],
                        ],
                        'required' => ['key', 'kind', 'label', 'details', 'discovered_at', 'last_observed_at'],
                        'additionalProperties' => false,
                    ],
                ],
                'systems' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['node_id' => ['type' => 'integer'], 'label' => ['type' => 'string']],
                        'required' => ['node_id', 'label'], 'additionalProperties' => false,
                    ],
                ],
                'scans' => [
                    'type' => 'object', 'properties' => ['survey' => $scan, 'system' => $scan],
                    'required' => ['survey', 'system'], 'additionalProperties' => false,
                ],
                'operations' => [
                    'type' => 'object',
                    'properties' => [
                        'survey' => $scan,
                        'mine' => [
                            'type' => 'object',
                            'properties' => [
                                'cycle_seconds' => ['type' => 'integer'], 'power_cost' => ['type' => 'number'],
                                'max_quantity' => ['type' => 'integer'],
                            ],
                            'required' => ['cycle_seconds', 'power_cost', 'max_quantity'], 'additionalProperties' => false,
                        ],
                        'salvage' => [
                            'type' => 'object',
                            'properties' => ['cycle_seconds' => ['type' => 'integer'], 'power_cost' => ['type' => 'number']],
                            'required' => ['cycle_seconds', 'power_cost'], 'additionalProperties' => false,
                        ],
                    ],
                    'required' => ['survey', 'mine', 'salvage'], 'additionalProperties' => false,
                ],
            ],
            'required' => ['node_id', 'current_node_id', 'survey_complete', 'discoveries', 'systems', 'scans', 'operations'],
            'additionalProperties' => false,
        ];
    }

    /** @return array<string, mixed> */
    public static function clock(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'server_time' => ['type' => 'string', 'format' => 'date-time'],
                'game_time' => ['type' => 'string', 'format' => 'date-time'],
                'speed' => ['type' => 'integer', 'minimum' => 1],
            ],
            'required' => ['server_time', 'game_time', 'speed'],
            'additionalProperties' => false,
        ];
    }

    /** @return array<string, mixed> */
    public static function action(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'], 'ship_post_id' => ['type' => 'integer'],
                'type' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['pending', 'running', 'fulfilled', 'partial', 'failed']],
                'params' => ['type' => 'object'], 'result' => ['type' => ['object', 'null']],
                'clock' => self::clock(),
                'real_seconds_until_checkpoint' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Estimated real wait until due. Zero can still mean awaiting processing.',
                ],
                'deferred_until' => ['type' => ['string', 'null']],
                'created_at' => ['type' => 'string'], 'updated_at' => ['type' => 'string'],
            ],
            'required' => ['id', 'ship_post_id', 'type', 'status', 'params', 'result', 'deferred_until', 'created_at', 'updated_at', 'clock', 'real_seconds_until_checkpoint'],
            'additionalProperties' => false,
        ];
    }
}

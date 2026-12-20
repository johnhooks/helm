<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Lib\GameClock;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\ShipLink\Resources\ShipStateResource;
use Helm\ShipLink\ShipFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

final class InspectShip
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ShipFactory $ships,
        private readonly PlayerPermissions $permissions,
        private readonly UserNodeRepository $nodes,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $ship = ['ship_id' => $id];
        $slots = ['core', 'drive', 'sensor', 'nav', 'shield'];

        wp_register_ability('helm/inspect-ship', [
            'label' => __('Inspect my ship', 'helm'),
            'description' => __('Read current ship state, power, shields, hourly regeneration, core life and effective ranges. Use state.current_action_id with get-action for the destination and arrival checkpoint. Position gives the last reached coordinates. Equipment maps slots to product IDs for get-product.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => $ship,
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'clock' => Schemas::clock(),
                    'ship_id' => $id, 'name' => ['type' => 'string'], 'state' => ['type' => 'object'],
                    'position' => Schemas::position(true),
                    'equipment' => [
                        'type' => 'object',
                        'properties' => array_fill_keys($slots, $id),
                        'required' => $slots,
                        'additionalProperties' => false,
                    ],
                    'power' => ['type' => 'number'], 'core_life' => ['type' => 'number'],
                    'recharge_per_hour' => [
                        'type' => 'number',
                        'description' => 'Power regenerated in MJ per hour at the current mode.',
                    ],
                    'output_multiplier' => [
                        'type' => 'number',
                        'description' => 'Effective core output factor including power mode.',
                    ],
                    'shields' => [
                        'type' => 'number',
                        'description' => 'Current shield strength in shield units.',
                    ],
                    'shield_regen_per_hour' => [
                        'type' => 'number',
                        'description' => 'Shield units regenerated per hour.',
                    ],
                    'sensor_range_ly' => ['type' => 'number'], 'jump_range_ly' => ['type' => 'number'],
                ],
                'required' => [
                    'clock', 'ship_id', 'name', 'state', 'position', 'equipment', 'power', 'core_life',
                    'recharge_per_hour', 'output_multiplier', 'shields', 'shield_regen_per_hour',
                    'sensor_range_ly', 'jump_range_ly',
                ],
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => true,
                    'destructive' => false,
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
            $ship = $this->ships->build((int) $input['ship_id']);
            $clock = $this->gameClock->sample();
        } catch (HelmException $error) {
            return $error->toRestError();
        }
        $nodeId = $ship->navigation()->getCurrentPosition();
        try {
            $node = $nodeId === null ? null : $this->nodes->get($ship->getOwnerId(), $nodeId)?->node;
        } catch (RuntimeException $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'navigation.ship_position_read_failed',
                'ship_id' => $ship->getId(),
                'node_id' => $nodeId,
                'exception' => $error,
            ]);
            return ErrorCode::NavigationNodeReadFailed->error(
                __('Unable to load the ship location. Try again later.', 'helm'),
                ['status' => ErrorCode::NavigationNodeReadFailed->httpStatus()]
            );
        }

        $loadout = $ship->getLoadout();
        $now = $clock->game;
        $power = $ship->power();
        $shields = $ship->shields();
        return [
            'clock' => $clock->toArray(),
            'position' => $node === null ? null : ['x' => $node->x, 'y' => $node->y, 'z' => $node->z],
            'equipment' => [
                'core' => $loadout->core()->product()->id,
                'drive' => $loadout->drive()->product()->id,
                'sensor' => $loadout->sensor()->product()->id,
                'nav' => $loadout->nav()->product()->id,
                'shield' => $loadout->shield()->product()->id,
            ],
            'ship_id' => $ship->getId(),
            'name' => $ship->getName(),
            'state' => (new ShipStateResource($ship->getState()))->resolve(),
            'power' => $power->getCurrentPower($now),
            'recharge_per_hour' => $power->getRegenRate(),
            'output_multiplier' => $power->getOutputMultiplier(),
            'shields' => $shields->getCurrentStrength($now),
            'shield_regen_per_hour' => $shields->getRegenRate(),
            'core_life' => $power->getCoreLife(),
            'sensor_range_ly' => $ship->sensors()->getRange(),
            'jump_range_ly' => $ship->propulsion()->getMaxRange(),
        ];
    }
}

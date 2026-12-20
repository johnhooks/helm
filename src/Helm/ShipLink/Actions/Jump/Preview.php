<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Jump;

use Helm\Core\ErrorCode;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Navigation\NavigationService;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\Ship;
use Helm\ShipLink\System\Power;

final readonly class Preview
{
    public function __construct(
        private readonly GameClock $gameClock,
        private Validator $validator,
        private NavigationService $navigation,
    ) {
    }

    /**
     * Estimate an immediate departure, stopping the simulation at the first
     * shortfall while still quoting the cost of the entire requested route.
     *
     * @return array<string, mixed>
     */
    public function forecast(Ship $ship, Params $params): array
    {
        $edges = $this->validator->route($ship, $params);
        $node = (int) $params->fromNodeId;
        $at = $this->gameClock->now();
        $drive = $ship->propulsion();
        $life = $ship->power()->getCoreLife();

        // Keep exact departure and recharge rounding without touching the real ship.
        $state = new ShipState([
            'ship_post_id' => $ship->getId(),
            'power_mode' => $ship->power()->getPowerMode(),
            'power_max' => $ship->power()->getMaxPower(),
            'power_full_at' => $ship->power()->getFullAt(),
        ]);
        $power = new Power($state, $ship->getLoadout(), $this->gameClock);
        $legs = [];
        $failure = null;
        $reason = null;
        foreach ($edges as $index => $edge) {
            $leg = $this->navigation->getRouteLeg($edges, $index, $node);
            if (is_wp_error($leg)) {
                throw new ActionException(ErrorCode::NavigationNoRoute, $leg->get_error_message());
            }

            $duration = $drive->getJumpDuration($edge->distance);
            $cost = $drive->calculatePowerCost($edge->distance);
            $core = $drive->calculateCoreCost($edge->distance);
            $wear = (int) ceil($core);
            $legs[] = [
                'edge_id' => $edge->edgeId,
                'from_node_id' => $node,
                'to_node_id' => $leg->toNodeId,
                'distance_ly' => $edge->distance,
                'duration_seconds' => $duration,
                'power_mj' => $cost,
                'core_cost' => $core,
                'core_wear' => $wear,
            ];
            $node = $leg->toNodeId;
            if ($failure !== null) {
                continue;
            }

            if ($power->getCurrentPower($at) < $cost) {
                $failure = $index + 1;
                $reason = 'insufficient_power';
            } elseif ($core > $life) {
                $failure = $index + 1;
                $reason = 'insufficient_core';
            } else {
                $state->power_full_at = $power->calculatePowerFullAtAfterConsumption($cost, $at);
                $at = Date::addSeconds($at, $duration);
                $life -= $wear;
            }
        }

        return [
            'legs' => $legs,
            'first_leg_seconds' => $legs[0]['duration_seconds'],
            'sufficient_core' => $ship->power()->getCoreLife() >= array_sum(array_column($legs, 'core_wear')),
            'total_distance_ly' => array_sum(array_column($legs, 'distance_ly')),
            'total_duration_seconds' => array_sum(array_column($legs, 'duration_seconds')),
            'total_power_mj' => array_sum(array_column($legs, 'power_mj')),
            'total_core_cost' => array_sum(array_column($legs, 'core_cost')),
            'total_core_wear' => array_sum(array_column($legs, 'core_wear')),
            'first_infeasible_leg' => $failure,
            'reason' => $reason,
        ];
    }
}

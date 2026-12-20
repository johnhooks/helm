<?php

declare(strict_types=1);

namespace Helm\ShipLink\Resources;

use Helm\Lib\GameClock;
use Helm\Resources\Resource;
use Helm\ShipLink\FittedComponent;
use Helm\ShipLink\Loadout;
use Helm\ShipLink\LoadoutSnapshot;
use Helm\ShipLink\System\Power;
use Helm\ShipLink\System\Propulsion;
use Helm\ShipLink\System\Sensors;

/**
 * Compare one replacement at a time against the same installed equipment.
 *
 * @extends Resource<LoadoutSnapshot>
 */
final class LoadoutResource extends Resource
{
    public function __construct(LoadoutSnapshot $snapshot, private readonly GameClock $gameClock)
    {
        parent::__construct($snapshot);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $snapshot = $this->resource;
        $current = $this->readings(new Loadout($snapshot->fitted));
        $fitted = [];
        foreach ($snapshot->fitted as $slot => $component) {
            $fitted[] = $this->part($component, $slot);
        }

        $spares = [];
        foreach ($snapshot->spares as $component) {
            $slot = $component->product()->type;
            if ($snapshot->replacement($slot, $component->id()) === null) {
                continue;
            }

            $proposed = new Loadout([$slot => $component] + $snapshot->fitted);
            $delta = [];
            foreach ($this->readings($proposed) as $key => $value) {
                $delta[$key] = round($value - $current[$key], 8);
            }
            $spares[] = $this->part($component, $slot) + ['delta' => $delta];
        }

        return [
            'ship_id' => $snapshot->state->ship_post_id,
            'revision' => $snapshot->toArray()['revision'],
            'power_mode' => $snapshot->state->power_mode->slug(),
            'current_action_id' => $snapshot->state->current_action_id,
            'fitted' => $fitted,
            'spares' => $spares,
            'readings' => $current,
        ];
    }

    /** @return array<string, mixed> */
    private function part(FittedComponent $component, string $slot): array
    {
        return [
            'slot' => $slot,
            'inventory_id' => $component->id(),
            'product_id' => $component->product()->id,
            'label' => $component->label(),
            'life' => $component->life(),
            'condition' => $component->condition(),
            'footprint' => $component->product()->footprint,
        ];
    }

    /** @return array<string, float|int> */
    private function readings(Loadout $loadout): array
    {
        $power = new Power($this->resource->state, $loadout, $this->gameClock);
        $drive = new Propulsion($loadout, $power);
        $sensors = new Sensors($loadout, $power);
        $nav = $loadout->nav()->product();
        $shield = $loadout->shield()->product();
        return [
            'speed_ly_per_day' => $drive->speedPerDay(),
            'jump_range_ly' => $drive->getMaxRange(),
            'recharge_per_hour' => $power->getRegenRate(),
            'sensor_range_ly' => $sensors->getRange(),
            'accuracy_percent' => $sensors->getScanSuccessChance() * 100,
            'nav_skill_percent' => ($nav->mult_a ?? 0) * 100,
            'nav_efficiency_percent' => ($nav->mult_b ?? 0) * 100,
            'shield_capacity' => $shield->capacity ?? 0,
            'shield_regen_per_hour' => $shield->rate ?? 0,
            'cargo_capacity' => $loadout->cargoCapacity(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Helm\Logging;

use DateTimeImmutable;
use Helm\ShipLink\Contracts\ShipLink;
use Helm\ShipLink\ShipFittingSlot;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/** Freeze the loaded ship before a buffered record can observe later mutations. */
final readonly class ShipProcessor implements ProcessorInterface
{
    public function __construct(private bool $detailed)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        foreach ($context as $key => $ship) {
            if (!$ship instanceof ShipLink) {
                continue;
            }

            unset($context[$key]);
            try {
                $id = $ship->getId();
                if ($key !== 'ship') {
                    $context[$key] = $id;
                    continue;
                }
                if (isset($context['ship_id']) && $context['ship_id'] !== $id) {
                    $context['ship_snapshot_error'] = 'id_mismatch';
                    continue;
                }
                $context['ship_id'] = $id;
                if ($this->detailed) {
                    $at = $context['checkpoint_at'] ?? null;
                    $context['ship'] = self::snapshot($ship, $at instanceof DateTimeImmutable ? $at : null);
                }
            } catch (Throwable) {
                $context['ship_snapshot_error'] = 'unavailable';
            }
        }
        return $record->with(context: $context);
    }

    /** @return array<string, mixed> */
    public static function snapshot(ShipLink $ship, ?DateTimeImmutable $at): array
    {
        $state = $ship->getState();
        $loadout = $ship->getLoadout();
        $equipment = [];
        foreach (ShipFittingSlot::cases() as $slot) {
            $part = $loadout->slot($slot);
            if ($part !== null) {
                $equipment[$slot->value] = [
                    'inventory_id' => $part->id(),
                    'product_id' => $part->product()->id,
                    'life' => $part->life(),
                    'condition' => $part->condition(),
                ];
            }
        }

        // Without an explicit game instant, only record the recovery anchors.
        return [
            'node_id' => $state->node_id,
            'current_action_id' => $state->current_action_id,
            'power_mode' => $state->power_mode->value,
            'power_max_mj' => $state->power_max,
            'power_full_at' => $state->power_full_at?->format(DATE_ATOM),
            'recharge_mj_per_hour' => $ship->power()->getRegenRate(),
            'output_multiplier' => $ship->power()->getOutputMultiplier(),
            'shields_max' => $state->shields_max,
            'shields_full_at' => $state->shields_full_at?->format(DATE_ATOM),
            'shield_regen_per_hour' => $ship->shields()->getRegenRate(),
            'hull_integrity' => $state->hull_integrity,
            'hull_max' => $state->hull_max,
            'equipment' => $equipment,
            'capacity_m3' => $loadout->cargoCapacity(),
        ] + ($at === null ? [] : [
            'evaluated_at' => $at->format(DATE_ATOM),
            'power_mj' => $ship->power()->getCurrentPower($at),
            'shields' => $ship->shields()->getCurrentStrength($at),
        ]);
    }
}

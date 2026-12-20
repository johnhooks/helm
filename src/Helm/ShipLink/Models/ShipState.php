<?php

declare(strict_types=1);

namespace Helm\ShipLink\Models;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\ShipLink\Components\PowerMode;
use Helm\StellarWP\Models\Model;
use Helm\StellarWP\Models\ModelPropertyDefinition;
use InvalidArgumentException;

/**
 * Ship operational state from the helm_ship_state table.
 *
 * This is a pure data model holding state that changes constantly:
 * power, shields, hull, location, current action.
 *
 * Cargo is tracked in helm_inventory (location_type=Ship, slot=NULL).
 *
 * @property int $ship_post_id
 * @property PowerMode $power_mode
 * @property DateTimeImmutable|null $power_full_at
 * @property float $power_max
 * @property DateTimeImmutable|null $shields_full_at
 * @property float $shields_max
 * @property float $hull_integrity
 * @property float $hull_max
 * @property int|null $node_id
 * @property int|null $current_action_id
 * @property DateTimeImmutable $created_at
 * @property DateTimeImmutable $updated_at
 */
final class ShipState extends Model
{
    /**
     * @inheritDoc
     */
    protected static function properties(): array
    {
        return [
            'ship_post_id' => (new ModelPropertyDefinition())
                ->type('int')
                ->required()
                ->readonly(),

            // Power state
            'power_mode' => (new ModelPropertyDefinition())
                ->type(PowerMode::class)
                ->castWith(static fn ($v) => $v instanceof PowerMode ? $v : PowerMode::from((int) $v))
                ->default(static fn () => PowerMode::Normal),
            'power_full_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->nullable()
                ->castWith(static fn ($v) => self::castDateTime($v)),
            'power_max' => (new ModelPropertyDefinition())
                ->type('float')
                ->default(100.0),

            // Shield state
            'shields_full_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->nullable()
                ->castWith(static fn ($v) => self::castDateTime($v)),
            'shields_max' => (new ModelPropertyDefinition())
                ->type('float')
                ->default(100.0),

            // Hull
            'hull_integrity' => (new ModelPropertyDefinition())
                ->type('float')
                ->default(100.0),
            'hull_max' => (new ModelPropertyDefinition())
                ->type('float')
                ->default(100.0),

            // Navigation (null = no position)
            'node_id' => (new ModelPropertyDefinition())
                ->type('int')
                ->nullable(),

            // Current action
            'current_action_id' => (new ModelPropertyDefinition())
                ->type('int')
                ->nullable()
                ->default(null),

            'created_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->castWith(static fn ($v) => self::castDateTime($v)),
            'updated_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->castWith(static fn ($v) => self::castDateTime($v)),
        ];
    }

    /**
     * Create default state for a new ship.
     *
     * Most defaults come from property definitions or database defaults.
     * This just sets the required ship_post_id and starting position.
     */
    public static function defaults(int $shipPostId, int $nodeId, ?DateTimeImmutable $now = null): self
    {
        if ($nodeId < 1) {
            throw new InvalidArgumentException('A new ship requires a starting node.');
        }

        return new self([
            'ship_post_id' => $shipPostId,
            'power_full_at' => $now ?? Date::now(),
            'shields_full_at' => $now ?? Date::now(),
            'node_id' => $nodeId,
        ]);
    }

    /**
     * Cast a value to DateTimeImmutable.
     */
    private static function castDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }

        if (!is_string($value)) {
            return null;
        }

        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
        return $dt !== false ? $dt : null;
    }
}

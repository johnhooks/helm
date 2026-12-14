<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Database\Schema;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Lib\Date;
use RuntimeException;

/**
 * Private observations and the narrowly typed shared state behind actionable finds.
 * @phpstan-import-type Deposit from DiscoveryRepository
 * @phpstan-import-type Wreck from DiscoveryRepository
 * @phpstan-import-type Observation from DiscoveryRepository
 */
final class WpdbDiscoveryRepository implements DiscoveryRepository
{
    public function __construct(
        private readonly InventoryRepository $inventory,
        private readonly ShipStateRepository $states,
    ) {
    }

    /** @return list<Observation> */
    public function known(int $userId, int $nodeId, bool $forUpdate = false): array
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT observation, discovered_at FROM {$table} WHERE user_id = %d AND node_id = %d ORDER BY id{$lock}",
            $userId,
            $nodeId
        ), ARRAY_A);
        self::checkRead();
        return array_map(static function (array $row): array {
            /** @var Observation $observation Persisted backend-produced observation. */
            $observation = json_decode($row['observation'], true, 512, JSON_THROW_ON_ERROR);
            return [...$observation, 'discovered_at' => (string) $row['discovered_at']];
        }, $rows);
    }

    public function scanWork(int $userId, int $nodeId, string $focus, bool $forUpdate = false): float
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $work = $wpdb->get_var($wpdb->prepare(
            "SELECT work FROM {$table} WHERE user_id = %d AND node_id = %d AND focus = %s{$lock}",
            $userId,
            $nodeId,
            $focus
        ));
        self::checkRead();
        return (float) $work;
    }

    public function addScanWork(int $userId, int $nodeId, string $focus, float $gain): float
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        $saved = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (user_id,node_id,focus,work) VALUES (%d,%d,%s,%s) ON DUPLICATE KEY UPDATE work = work + VALUES(work)",
            $userId,
            $nodeId,
            $focus,
            sprintf('%.12F', $gain)
        ));
        if ($saved === false) {
            throw new RuntimeException('Could not add system scan work.');
        }
        return $this->scanWork($userId, $nodeId, $focus, true);
    }

    /** Serialize discovery/materialization within a system without advancing a shared cursor. */
    public function lockSystem(int $nodeId): void
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_NAV_NODES);
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id = %d FOR UPDATE", $nodeId)) === null) {
            throw new RuntimeException('System no longer exists.');
        }
    }

    /** @param Observation $observation */
    public function remember(int $userId, int $nodeId, array $observation): void
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (user_id,node_id,discovery_key,observation,discovered_at)
             VALUES (%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE observation = VALUES(observation)",
            $userId,
            $nodeId,
            $observation['key'],
            wp_json_encode($observation),
            Date::nowString()
        ));
        self::check($result);
    }

    /** @return Deposit|null */
    public function deposit(int $nodeId, string $key, bool $lock = false): ?array
    {
        $deposit = $this->find(Schema::TABLE_RESOURCE_DEPOSITS, $nodeId, $key, $lock);
        return $deposit === null ? null : [
            'node_id' => (int) $deposit['node_id'], 'discovery_key' => (string) $deposit['discovery_key'],
            'resource_slug' => (string) $deposit['resource_slug'],
            'initial_units' => (int) $deposit['initial_units'], 'remaining_units' => (int) $deposit['remaining_units'],
        ];
    }

    /** @return Wreck|null */
    public function wreck(int $nodeId, string $key, bool $lock = false): ?array
    {
        global $wpdb;
        $wreck = $this->find(Schema::TABLE_DERELICTS, $nodeId, $key, $lock);
        if ($wreck === null) {
            return null;
        }
        $states = Schema::table(Schema::TABLE_SHIP_STATE);
        $suffix = $lock ? ' FOR UPDATE' : '';
        // Return current identity/state data; eligibility is a shared domain rule.
        $ship = $wpdb->get_row($wpdb->prepare(
            "SELECT p.post_author AS owner_id, s.node_id, s.current_action_id
             FROM {$wpdb->posts} p JOIN {$states} s ON s.ship_post_id = p.ID
             WHERE p.ID = %d AND p.post_type = %s AND p.post_status IN ('private','publish'){$suffix}",
            (int) $wreck['ship_post_id'],
            PostTypeRegistry::POST_TYPE_SHIP
        ), ARRAY_A);
        self::checkRead();
        $snapshot = $ship === null ? null : [
            'owner_id' => (int) $ship['owner_id'],
            'node_id' => $ship['node_id'] === null ? null : (int) $ship['node_id'],
            'current_action_id' => $ship['current_action_id'] === null ? null : (int) $ship['current_action_id'],
        ];
        return [
            'node_id' => (int) $wreck['node_id'], 'discovery_key' => (string) $wreck['discovery_key'],
            'ship_post_id' => (int) $wreck['ship_post_id'], 'status' => (string) $wreck['status'],
            'ship' => $snapshot,
        ];
    }

    /** @return array<string, mixed>|null */
    private function find(string $name, int $nodeId, string $key, bool $lock): ?array
    {
        global $wpdb;
        $table = Schema::table($name);
        $suffix = $lock ? ' FOR UPDATE' : '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE node_id = %d AND discovery_key = %s{$suffix}",
            $nodeId,
            $key
        ), ARRAY_A);
        self::checkRead();
        return $row;
    }

    public function knownSystemIds(int $userId): array
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $nodes = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT node_id FROM {$table} WHERE user_id = %d ORDER BY node_id", $userId));
        self::checkRead();
        return array_map('intval', $nodes);
    }

    public function createDeposit(int $nodeId, string $key, string $resource, int $units): void
    {
        global $wpdb;
        self::check($wpdb->insert(Schema::table(Schema::TABLE_RESOURCE_DEPOSITS), [
            'node_id' => $nodeId, 'discovery_key' => $key, 'resource_slug' => $resource,
            'initial_units' => $units, 'remaining_units' => $units,
        ]));
    }

    public function setRemainingUnits(int $nodeId, string $key, int $units): void
    {
        global $wpdb;
        self::check($wpdb->update(Schema::table(Schema::TABLE_RESOURCE_DEPOSITS), ['remaining_units' => $units], ['node_id' => $nodeId, 'discovery_key' => $key]));
    }

    public function createWreck(int $nodeId, string $key, DerelictBlueprint $blueprint): void
    {
        global $wpdb;
        $shipId = wp_insert_post([
            'post_type' => PostTypeRegistry::POST_TYPE_SHIP, 'post_status' => 'private', 'post_title' => $blueprint->label, 'post_author' => 0,
            'meta_input' => [PostTypeRegistry::META_SHIP_ID => wp_generate_uuid4()],
        ], true);
        if (is_wp_error($shipId) || $shipId === 0) {
            throw new RuntimeException('Unable to create derelict ship.');
        }
        self::check($this->states->insert($blueprint->state($shipId, $nodeId)));
        self::check($this->inventory->insert($blueprint->module($shipId, $nodeId, $key)));
        self::check($wpdb->insert(Schema::table(Schema::TABLE_DERELICTS), [
            'node_id' => $nodeId, 'discovery_key' => $key, 'ship_post_id' => $shipId, 'status' => 'salvageable',
        ]));
    }

    public function setWreckStatus(int $nodeId, string $key, string $status): void
    {
        global $wpdb;
        self::check($wpdb->update(Schema::table(Schema::TABLE_DERELICTS), ['status' => $status], ['node_id' => $nodeId, 'discovery_key' => $key]));
    }

    private static function checkRead(): void
    {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Unable to read exploration state.');
        }
    }

    private static function check(int|bool $result): void
    {
        if ($result === false) {
            throw new RuntimeException('Unable to persist exploration state.');
        }
    }
}

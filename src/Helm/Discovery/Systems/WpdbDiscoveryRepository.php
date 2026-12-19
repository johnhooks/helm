<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use Helm\Database\Schema;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\PostTypes\PostTypeRegistry;
use Helm\ShipLink\Contracts\ShipStateRepository;
use InvalidArgumentException;
use JsonException;
use mysqli;
use RuntimeException;

/**
 * Private observations and the narrowly typed shared state behind actionable finds.
 * @phpstan-import-type Deposit from DiscoveryRepository
 * @phpstan-import-type Wreck from DiscoveryRepository
 */
final class WpdbDiscoveryRepository implements DiscoveryRepository
{
    public function __construct(
        private readonly InventoryRepository $inventory,
        private readonly ShipStateRepository $states,
    ) {
    }

    /** @return list<Observation> */
    public function known(int $userId, int $nodeId): array
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT discovery_key, observation, discovered_at FROM {$table} WHERE user_id = %d AND node_id = %d ORDER BY id",
            $userId,
            $nodeId
        ), ARRAY_A);
        self::checkRead("read observations for pilot {$userId} at node {$nodeId}");
        return array_map(static fn (array $row) => self::decodeObservation($row, $userId, $nodeId), $rows);
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    public function knownKeys(int $userId, int $nodeId, array $keys, bool $forUpdate = false): array
    {
        if ($keys === []) {
            return [];
        }

        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $placeholders = implode(', ', array_fill(0, count($keys), '%s'));
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $matches = $wpdb->get_col($wpdb->prepare(
            "SELECT discovery_key FROM {$table}
             WHERE user_id = %d AND node_id = %d AND discovery_key IN ({$placeholders}){$lock}",
            $userId,
            $nodeId,
            ...$keys,
        ));
        self::checkRead("read survey keys for pilot {$userId} at node {$nodeId}");

        // WordPress collations can match keys that differ by case or trailing spaces.
        return array_values(array_intersect($keys, $matches));
    }

    public function knownByKey(int $userId, int $nodeId, string $key): ?Observation
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT discovery_key, observation, discovered_at FROM {$table}
             WHERE user_id = %d AND node_id = %d AND discovery_key = %s",
            $userId,
            $nodeId,
            $key,
        ), ARRAY_A);
        self::checkRead("read observation {$key} for pilot {$userId} at node {$nodeId}");
        // The database collation can match a different case or ignore trailing spaces.
        if ($row === null || $row['discovery_key'] !== $key) {
            return null;
        }
        return self::decodeObservation($row, $userId, $nodeId);
    }

    /** @param array<string, string> $row */
    private static function decodeObservation(array $row, int $userId, int $nodeId): Observation
    {
        $key = $row['discovery_key'];
        try {
            $data = json_decode($row['observation'], true, 512, JSON_THROW_ON_ERROR);
            if (($data['key'] ?? null) !== $key) {
                throw new InvalidArgumentException('Stored observation does not match its discovery key.');
            }
            return Observation::fromArray([...$data, 'discovered_at' => $row['discovered_at']]);
        } catch (JsonException | InvalidArgumentException $error) {
            throw new RuntimeException("Invalid observation {$key} for pilot {$userId} at node {$nodeId}.", previous: $error);
        }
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
        // With snapshot isolation, MariaDB can reject the locking read itself (ER_CHECKREAD).
        if (
            $forUpdate && $focus === ScanFocus::Survey->value && $wpdb->last_error !== ''
            && $wpdb->dbh instanceof mysqli && $wpdb->dbh->errno === 1020
        ) {
            throw new SurveyProgressChanged("Survey work changed for pilot {$userId} at node {$nodeId}: {$wpdb->last_error}");
        }
        self::checkRead("read {$focus} work for pilot {$userId} at node {$nodeId}");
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
        self::check($saved, "add {$focus} work for pilot {$userId} at node {$nodeId}");
        return $this->scanWork($userId, $nodeId, $focus, true);
    }

    /** Serialize discovery/materialization within a system without advancing a shared cursor. */
    public function lockSystem(int $nodeId): void
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_NAV_NODES);
        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id = %d FOR UPDATE", $nodeId));
        self::checkRead("lock node {$nodeId}");
        if ($id === null) {
            throw new RuntimeException("System node {$nodeId} no longer exists.");
        }
    }

    public function progress(int $userId, int $nodeId, SearchKind $kind): SearchProgress
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT work, finds, next_work FROM {$table} WHERE user_id = %d AND node_id = %d AND focus = %s FOR UPDATE",
            $userId,
            $nodeId,
            $kind->value,
        ), ARRAY_A);
        self::checkRead("read {$kind->value} progress for pilot {$userId} at node {$nodeId}");
        return $row === null ? new SearchProgress() : new SearchProgress(
            (float) $row['work'],
            (int) $row['finds'],
            (float) $row['next_work'],
        );
    }

    public function saveProgress(int $userId, int $nodeId, SearchKind $kind, SearchProgress $progress): void
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        self::check($wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (user_id,node_id,focus,work,finds,next_work) VALUES (%d,%d,%s,%.12f,%d,%.12f)
             ON DUPLICATE KEY UPDATE work = VALUES(work), finds = VALUES(finds), next_work = VALUES(next_work)",
            $userId,
            $nodeId,
            $kind->value,
            $progress->work,
            $progress->finds,
            $progress->nextWork,
        )), "save {$kind->value} progress for pilot {$userId} at node {$nodeId}");
    }

    public function allocateIndex(int $nodeId, SearchKind $kind): int
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_FIND_SEQUENCES);
        self::check($wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (node_id,kind,last_index) VALUES (%d,%s,1)
             ON DUPLICATE KEY UPDATE last_index = last_index + 1",
            $nodeId,
            $kind->value,
        )), "allocate {$kind->value} sequence at node {$nodeId}");
        $index = $wpdb->get_var($wpdb->prepare(
            "SELECT last_index FROM {$table} WHERE node_id = %d AND kind = %s FOR UPDATE",
            $nodeId,
            $kind->value,
        ));
        self::checkRead("read {$kind->value} sequence at node {$nodeId}");
        if ($index === null) {
            throw new RuntimeException("Missing {$kind->value} sequence at node {$nodeId}.");
        }
        return (int) $index;
    }

    /** @return list<string> */
    public function availableKeys(int $userId, int $nodeId, SearchKind $kind): array
    {
        global $wpdb;
        $known = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $deposits = Schema::table(Schema::TABLE_RESOURCE_DEPOSITS);
        $wrecks = Schema::table(Schema::TABLE_DERELICTS);
        $states = Schema::table(Schema::TABLE_SHIP_STATE);
        $inventory = Schema::table(Schema::TABLE_INVENTORY);

        // A locking range scan can lock unrelated systems. DiscoveryService
        // locks the selected object and records new knowledge atomically.
        if ($kind === SearchKind::Resources) {
            $sql = $wpdb->prepare(
                "SELECT d.discovery_key FROM {$deposits} d
                 LEFT JOIN {$known} k ON k.node_id = d.node_id AND k.discovery_key = d.discovery_key AND k.user_id = %d
                 WHERE d.node_id = %d AND d.remaining_units > 0 AND k.id IS NULL
                 ORDER BY d.discovery_key",
                $userId,
                $nodeId,
            );
        } else {
            $sql = $wpdb->prepare(
                "SELECT DISTINCT d.discovery_key FROM {$wrecks} d
                 JOIN {$wpdb->posts} p ON p.ID = d.ship_post_id AND p.post_author = 0
                 JOIN {$states} s ON s.ship_post_id = d.ship_post_id AND s.node_id = d.node_id
                 JOIN {$inventory} i ON i.location_id = d.ship_post_id AND i.location_type = %d AND i.user_id = 0
                 LEFT JOIN {$known} k ON k.node_id = d.node_id AND k.discovery_key = d.discovery_key AND k.user_id = %d
                 WHERE d.node_id = %d AND d.status = 'salvageable' AND k.id IS NULL
                 AND s.current_action_id IS NULL AND p.post_type = %s AND p.post_status IN ('private','publish')
                 ORDER BY d.discovery_key",
                LocationType::Ship->value,
                $userId,
                $nodeId,
                PostTypeRegistry::POST_TYPE_SHIP,
            );
        }
        $keys = $wpdb->get_col($sql);
        self::checkRead("list {$kind->value} for pilot {$userId} at node {$nodeId}");
        return array_values($keys);
    }

    /** @return array<string, int> */
    public function reserves(int $userId, int $nodeId): array
    {
        global $wpdb;
        $known = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $deposits = Schema::table(Schema::TABLE_RESOURCE_DEPOSITS);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT d.discovery_key, d.remaining_units FROM {$known} k
             JOIN {$deposits} d ON d.node_id = k.node_id AND d.discovery_key = k.discovery_key
             WHERE k.user_id = %d AND k.node_id = %d",
            $userId,
            $nodeId,
        ), ARRAY_A);
        self::checkRead("read reserves for pilot {$userId} at node {$nodeId}");
        $reserves = [];
        foreach ($rows as $row) {
            $reserves[$row['discovery_key']] = (int) $row['remaining_units'];
        }
        return $reserves;
    }

    public function remember(int $userId, int $nodeId, Observation $observation): bool
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (user_id,node_id,discovery_key,observation,discovered_at)
             VALUES (%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE id = id",
            $userId,
            $nodeId,
            $observation->key,
            wp_json_encode($observation->toFinding()),
            Date::toString($observation->discoveredAt)
        ));
        self::check($result, "record {$observation->key} for pilot {$userId} at node {$nodeId}");
        return $result === 1;
    }

    public function updateObservation(int $userId, int $nodeId, Observation $observation): void
    {
        global $wpdb;
        $key = $observation->key;
        $result = $wpdb->update(
            Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE),
            ['observation' => wp_json_encode($observation->toFinding())],
            ['user_id' => $userId, 'node_id' => $nodeId, 'discovery_key' => $key]
        );
        self::check($result, "update {$key} for pilot {$userId} at node {$nodeId}");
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
        self::checkRead("read wreck ship {$wreck['ship_post_id']} at node {$nodeId}");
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
        self::checkRead("read {$name} target {$key} at node {$nodeId}");
        return $row;
    }

    public function knownSystemIds(int $userId): array
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $nodes = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT node_id FROM {$table} WHERE user_id = %d ORDER BY node_id", $userId));
        self::checkRead("list systems for pilot {$userId}");
        return array_map('intval', $nodes);
    }

    /** @return Deposit */
    public function ensureDeposit(int $nodeId, string $key, string $resource, int $units): array
    {
        global $wpdb;
        $table = Schema::table(Schema::TABLE_RESOURCE_DEPOSITS);
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (node_id,discovery_key,resource_slug,initial_units,remaining_units)
             VALUES (%d,%s,%s,%d,%d) ON DUPLICATE KEY UPDATE id = id",
            $nodeId,
            $key,
            $resource,
            $units,
            $units
        ));
        self::check($result, "ensure deposit {$key} at node {$nodeId}");
        // Our own insert is already visible and locked. A second locking read
        // on the secondary index can block inserts for unrelated nodes.
        return $this->deposit($nodeId, $key, lock: $result !== 1)
            ?? throw new RuntimeException("Missing deposit {$key} at node {$nodeId} after insert.");
    }

    public function setRemainingUnits(int $nodeId, string $key, int $units): void
    {
        global $wpdb;
        $result = $wpdb->update(
            Schema::table(Schema::TABLE_RESOURCE_DEPOSITS),
            ['remaining_units' => $units],
            ['node_id' => $nodeId, 'discovery_key' => $key]
        );
        self::check($result, "update deposit {$key} at node {$nodeId}");
    }

    public function createWreck(int $nodeId, string $key, DerelictBlueprint $blueprint): void
    {
        global $wpdb;
        $shipId = wp_insert_post([
            'post_type' => PostTypeRegistry::POST_TYPE_SHIP, 'post_status' => 'private', 'post_title' => $blueprint->label, 'post_author' => 0,
            'meta_input' => [PostTypeRegistry::META_SHIP_ID => wp_generate_uuid4()],
        ], true);
        if (is_wp_error($shipId)) {
            throw new RuntimeException("Unable to create wreck {$key} at node {$nodeId}: " . $shipId->get_error_message());
        }
        if ($shipId === 0) {
            throw new RuntimeException("Unable to create wreck {$key} at node {$nodeId}: " . $wpdb->last_error);
        }
        self::check($this->states->insert($blueprint->state($shipId, $nodeId)), "create wreck state for ship {$shipId} at node {$nodeId}");
        self::check($this->inventory->insert($blueprint->module($shipId, $nodeId, $key)), "add module to wreck {$key} at node {$nodeId}");
        self::check($wpdb->insert(Schema::table(Schema::TABLE_DERELICTS), [
            'node_id' => $nodeId, 'discovery_key' => $key, 'ship_post_id' => $shipId, 'status' => 'salvageable',
        ]), "register wreck {$key} at node {$nodeId}");
    }

    public function setWreckStatus(int $nodeId, string $key, string $status): void
    {
        global $wpdb;
        $result = $wpdb->update(
            Schema::table(Schema::TABLE_DERELICTS),
            ['status' => $status],
            ['node_id' => $nodeId, 'discovery_key' => $key]
        );
        self::check($result, "update wreck {$key} at node {$nodeId}");
    }

    private static function checkRead(string $operation): void
    {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            throw new RuntimeException("Unable to {$operation}: " . $wpdb->last_error);
        }
    }

    private static function check(int|bool $result, string $operation): void
    {
        global $wpdb;
        if ($result === false) {
            throw new RuntimeException("Unable to {$operation}: " . $wpdb->last_error);
        }
    }
}

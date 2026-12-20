<?php

declare(strict_types=1);

namespace Helm\Origin;

use Helm\Database\QueryFailure;
use RuntimeException;

/**
 * Origin - The central game server.
 *
 * Origin holds all truth: ships, discoveries, economy, generation.
 * This class provides access to the Origin configuration and
 * serves as the entry point for Origin operations.
 */
final class Origin
{
    private const CLOCK_OPTION = 'helm_game_clock';
    private const OPTION_NAME = 'helm_origin';

    private bool $detached = false;

    private ?OriginConfig $config = null;

    /** Construct a detached origin without reading or writing WordPress options. */
    public static function detached(OriginConfig $config): self
    {
        $origin = new self();
        $origin->config = $config;
        $origin->detached = true;
        return $origin;
    }

    /**
     * Get the current Origin configuration.
     *
     * @throws RuntimeException If Origin has not been initialized.
     */
    public function config(): OriginConfig
    {
        if ($this->config === null) {
            $this->config = $this->load();

            if ($this->config === null) {
                throw new RuntimeException(
                    'Origin has not been initialized. Run: wp helm origin init'
                );
            }
        }

        return $this->config;
    }

    /**
     * Check if Origin has been initialized.
     */
    public function isInitialized(): bool
    {
        return $this->load() !== null;
    }

    /**
     * Initialize a new Origin.
     *
     * @throws RuntimeException If Origin already exists.
     */
    public function initialize(string $id, ?string $masterSeed = null): OriginConfig
    {
        if ($this->isInitialized()) {
            throw new RuntimeException('Origin already initialized.');
        }

        $config = new OriginConfig(
            id: $id,
            masterSeed: $masterSeed ?? $this->generateMasterSeed(),
            knownSpaceThreshold: 3,
            createdAt: time(),
        );

        $this->save($config);
        $this->config = $config;

        return $config;
    }

    /** Read directly so a database failure cannot masquerade as an unconfigured clock. */
    public function clockState(bool $forUpdate = false): ClockState
    {
        if ($this->detached) {
            return new ClockState();
        }

        global $wpdb;

        $sql = $wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::CLOCK_OPTION);
        $row = $wpdb->get_row($forUpdate ? $sql . ' FOR UPDATE' : $sql);

        if ($wpdb->last_error !== '') {
            throw new QueryFailure('Unable to read Origin clock: ' . $wpdb->last_error);
        }
        if ($row === null) {
            return new ClockState();
        }

        $data = json_decode($row->option_value, true);
        if (
            !is_int($data['realAnchor'] ?? null) || !is_int($data['gameAnchor'] ?? null)
            || !is_int($data['speed'] ?? null) || $data['speed'] < 1
        ) {
            throw new QueryFailure('Invalid stored Origin clock.');
        }

        return new ClockState($data['realAnchor'], $data['gameAnchor'], $data['speed']);
    }

    public function saveClockState(ClockState $state): void
    {
        if ($this->detached) {
            throw new RuntimeException('Cannot change the Origin clock from a simulation.');
        }

        global $wpdb;

        $saved = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')
            ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
            $wpdb->options,
            self::CLOCK_OPTION,
            wp_json_encode($state)
        ));

        if ($saved === false) {
            throw new QueryFailure('Unable to save Origin clock: ' . $wpdb->last_error);
        }
    }

    /**
     * Generate a deterministic seed for a star system.
     */
    public function systemSeed(string $starId, int $algorithmVersion = 1): string
    {
        return hash(
            'sha256',
            $this->config()->masterSeed . ':' . $starId . ':v' . $algorithmVersion
        );
    }

    /**
     * Reset Origin (for testing).
     */
    public function reset(): void
    {
        delete_option(self::OPTION_NAME);

        // Force-clear WP object cache. After a test transaction rollback
        // the DB row may be gone but delete_option() only clears cache
        // when the DB delete succeeds. This ensures a clean state.
        wp_cache_delete(self::OPTION_NAME, 'options');

        $this->config = null;
    }

    /**
     * Load config from wp_options.
     */
    private function load(): ?OriginConfig
    {
        $data = get_option(self::OPTION_NAME);

        if (! is_array($data) || $data === []) {
            return null;
        }

        return OriginConfig::fromRow($data);
    }

    /**
     * Save config to wp_options.
     */
    private function save(OriginConfig $config): void
    {
        update_option(self::OPTION_NAME, $config->toRow(), false);
    }

    /**
     * Generate a cryptographically secure master seed.
     */
    private function generateMasterSeed(): string
    {
        return bin2hex(random_bytes(32));
    }
}

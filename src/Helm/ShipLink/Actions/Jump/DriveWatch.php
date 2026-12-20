<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Jump;

use Helm\Core\ErrorCode;
use Helm\Database\Schema;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\RandomSource;
use Helm\PostTypes\PostTypeRegistry;
use Psr\Log\LoggerInterface;
use WP_Error;

/**
 * Passive awareness at the two endpoints. Runs inside the jump transaction.
 * The observer snapshot is taken at actual transfer, even on a late worker.
 */
final class DriveWatch
{
    public function __construct(
        private readonly RandomSource $random,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function record(int $action, int $leg, int $owner, int $from, int $to): void
    {
        global $wpdb;
        $table = $wpdb->prefix . Schema::TABLE_DRIVE_OBSERVATIONS;
        $states = $wpdb->prefix . Schema::TABLE_SHIP_STATE;
        $now = Date::nowString();

        // Observer zero seals the sample, including misses and empty systems.
        $claimed = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (action_id, leg, observer_id, user_id, local_node, observed_at)
            VALUES (%d, %d, 0, 0, 0, %s)",
            $table,
            $action,
            $leg,
            $now
        ));
        if ($claimed !== 1) {
            return;
        }

        $receivers = $wpdb->get_results($wpdb->prepare(
            "SELECT s.ship_post_id, s.node_id, p.post_author FROM %i s
            JOIN %i p ON p.ID = s.ship_post_id
            WHERE s.node_id IN (%d, %d) AND p.post_type = %s AND p.post_status = 'publish'
            AND p.post_author > 0 AND p.post_author <> %d ORDER BY s.ship_post_id",
            $states,
            $wpdb->posts,
            $from,
            $to,
            PostTypeRegistry::POST_TYPE_SHIP,
            $owner
        ));

        foreach ($receivers as $receiver) {
            // Independent receiver phase within one passive five-minute sample.
            $delay = 300 * $this->random->next();
            $chance = self::chance((int) $receiver->node_id === $from, $delay);
            if ($this->random->next() >= $chance) {
                continue;
            }

            $wpdb->insert($table, [
                'action_id' => $action,
                'leg' => $leg,
                'observer_id' => $receiver->ship_post_id,
                'user_id' => $receiver->post_author,
                'local_node' => $receiver->node_id,
                'observed_at' => $now,
            ]);
        }
    }

    public static function chance(bool $departure, float $delay): float
    {
        // Prototype attack and release envelopes, using the passive DSP sigmoid.
        if ($departure && $delay >= 120) {
            return 0;
        }
        $snr = $departure ? 14 : 13 * exp(-$delay / 240);
        return min(0.95, 1 / (1 + exp(-0.5 * ($snr - 8))));
    }

    /**
     * @return list<array{local_node: int, observed_at: string}>|WP_Error
     */
    public function history(int $user, int $ship): array|WP_Error
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT local_node, observed_at FROM %i WHERE user_id = %d AND observer_id = %d
            ORDER BY observed_at DESC, action_id DESC, leg DESC LIMIT 20',
            $wpdb->prefix . Schema::TABLE_DRIVE_OBSERVATIONS,
            $user,
            $ship
        ));
        if ($rows === null || $wpdb->last_error !== '') {
            $this->logger->error('Operation {event} failed', [
                'event' => 'ship.observations_read_failed',
                'ship_id' => $ship,
                'user_id' => $user,
                'reason' => $wpdb->last_error,
            ]);
            return ErrorCode::ShipObservationsReadFailed->error(
                __('Unable to load drive observations. Try again later.', 'helm'),
                ['status' => ErrorCode::ShipObservationsReadFailed->httpStatus()]
            );
        }

        $history = [];
        foreach ($rows as $row) {
            $history[] = [
                'local_node' => (int) $row->local_node,
                'observed_at' => Date::fromString($row->observed_at)->format(DATE_ATOM),
            ];
        }
        return $history;
    }
}

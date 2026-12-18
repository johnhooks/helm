<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use Helm\Lib\Date;
use Helm\ShipLog\Contracts\VisitRepository;
use RuntimeException;

final class CommentVisitRepository implements VisitRepository
{
    private const REMOVED = '_helm_removed_departure_';
    private const VISIT = '_helm_visit';
    private const SHIP = '_helm_ship';
    private const JUMP = '_helm_departure_action';

    public function arrive(int $star, int $pilot, int $jump): array
    {
        global $wpdb;
        // Serialize firsts at transfer, independent of departure order or moderation.
        if (!$wpdb->get_var($wpdb->prepare('SELECT ID FROM %i WHERE ID = %d FOR UPDATE', $wpdb->posts, $star))) {
            throw new RuntimeException('Cannot lock the arrival system.');
        }
        return [
            'firstArrival' => $this->first($star, '_helm_arrival', $jump),
            'firstVisit' => $this->first($star, '_helm_arrival_' . $pilot, $jump),
        ];
    }

    private function first(int $star, string $key, int $jump): bool
    {
        global $wpdb;
        // Locking reads see the latest committed claim, even under repeatable read.
        $claim = $wpdb->get_var($wpdb->prepare(
            'SELECT meta_value FROM %i WHERE post_id = %d AND meta_key = %s LIMIT 1 FOR UPDATE',
            $wpdb->postmeta,
            $star,
            $key
        ));
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Could not read the first arrival.');
        }
        if ($claim !== null) {
            return (int) $claim === $jump;
        }
        if (!add_post_meta($star, $key, $jump)) {
            throw new RuntimeException('Could not record the first arrival.');
        }
        return true;
    }

    /** Preserve the moderation decision when WordPress removes the delivery marker. */
    public function removing(int $commentId): void
    {
        $data = get_comment_meta($commentId, self::VISIT, true);
        if (is_array($data) && isset($data['shipId'], $data['jumpId'])) {
            add_post_meta($data['shipId'], self::REMOVED . $data['jumpId'], 1, true);
        }
    }

    public function delivered(Visit $visit): bool
    {
        global $wpdb;
        if ($this->commentId($visit->jumpId) !== null) {
            return true;
        }
        $removed = $wpdb->get_var($wpdb->prepare(
            'SELECT meta_id FROM %i WHERE post_id = %d AND meta_key = %s LIMIT 1',
            $wpdb->postmeta,
            $visit->shipId,
            self::REMOVED . $visit->jumpId
        ));
        if ($wpdb->last_error !== '') {
            throw new RuntimeException("Could not check removal of departure {$visit->jumpId}: {$wpdb->last_error}");
        }
        return $removed !== null;
    }

    /** Delivery survives moderation and must be visible even when comment filters hide the entry. */
    private function commentId(int $jump): ?int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare(
            'SELECT comment_id FROM %i WHERE meta_key = %s AND meta_value = %s LIMIT 1',
            $wpdb->commentmeta,
            self::JUMP,
            (string) $jump
        ));
        if ($wpdb->last_error !== '') {
            throw new RuntimeException("Could not check delivery of departure {$jump}: {$wpdb->last_error}");
        }
        return $id === null ? null : (int) $id;
    }

    public function find(int $jump): ?Visit
    {
        $id = $this->commentId($jump);
        if ($id === null) {
            return null;
        }
        $data = get_comment_meta($id, self::VISIT, true);
        if (!is_array($data)) {
            throw new RuntimeException("Missing visit for departure {$jump}.");
        }
        return Visit::fromArray($data);
    }

    public function history(Visit $visit, int $star): SystemHistory
    {
        $now = Date::now();
        $query = [
            'type' => 'comment',
            'status' => 'approve',
            'post_status' => 'publish',
            'meta_key' => self::SHIP,
            'number' => SystemHistory::LIMIT,
            'orderby' => ['comment_date_gmt' => 'DESC', 'comment_ID' => 'DESC'],
            'date_query' => [['column' => 'comment_date_gmt', 'before' => Date::toString($now), 'inclusive' => true]],
        ];
        $entries = [];
        foreach (get_comments($query + ['post_id' => $star]) as $entry) {
            $ship = (int) get_comment_meta((int) $entry->comment_ID, self::SHIP, true);
            // Only compare the counts already shown in this ship's public summary.
            $data = $ship === $visit->shipId ? get_comment_meta((int) $entry->comment_ID, self::VISIT, true) : [];
            $entries[] = [
                'ship' => $ship,
                'name' => $entry->comment_author,
                'published' => Date::fromString($entry->comment_date_gmt)->getTimestamp(),
                'text' => $entry->comment_content,
                'discoveries' => (int) ($data['facts']['discoveries'] ?? 0),
                'passages' => (int) ($data['facts']['passages'] ?? 0),
            ];
        }

        $shipReports = [];
        foreach (get_comments($query + ['meta_value' => (string) $visit->shipId]) as $entry) {
            if (get_post_field('post_password', (int) $entry->comment_post_ID, 'raw') === '') {
                $shipReports[] = $entry->comment_content;
            }
        }
        return SystemHistory::fromEntries(
            $now->getTimestamp(),
            $visit->shipId,
            sanitize_text_field($visit->shipName),
            $entries,
            $shipReports
        );
    }

    public function publish(Visit $visit, int $star, string $text): void
    {
        $id = wp_insert_comment(wp_slash([
            'comment_post_ID' => $star,
            'comment_author' => sanitize_text_field($visit->shipName),
            'comment_content' => $text,
            'comment_type' => 'comment',
            'comment_approved' => 1,
            'user_id' => 0,
        ]));
        if (
            !$id || !add_comment_meta($id, self::JUMP, $visit->jumpId, true)
            || !add_comment_meta($id, self::SHIP, $visit->shipId, true)
            || !add_comment_meta($id, self::VISIT, wp_slash($visit->toArray()), true)
        ) {
            throw new RuntimeException("Could not save the departure log for jump {$visit->jumpId}.");
        }
    }

    public function details(string $details, int $commentId): string
    {
        $data = get_comment_meta($commentId, self::VISIT, true);
        return is_array($data) ? Visit::fromArray($data)->facts->details() : $details;
    }
}

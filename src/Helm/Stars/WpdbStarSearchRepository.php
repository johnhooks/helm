<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Celestials\CelestialType;
use Helm\Database\Schema;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Stars\Contracts\StarSearchRepository;
use RuntimeException;

final class WpdbStarSearchRepository implements StarSearchRepository
{
    public function search(int $userId, string $query, int $limit): array
    {
        global $wpdb;

        // Include private discoveries before limiting the results. Several stars can share a node.
        $like = '%' . $wpdb->esc_like($query) . '%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT n.id AS node_id, p.post_title, catalog.meta_value AS catalog_id
             FROM %i p
             JOIN %i catalog ON catalog.post_id = p.ID AND catalog.meta_key = %s
             JOIN %i c ON c.content_id = p.ID AND c.content_type = p.post_type
             JOIN %i n ON n.id = c.node_id AND n.type = %d
             LEFT JOIN %i u ON u.node_id = n.id AND u.user_id = %d
             WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
               AND (n.visibility = %d OR u.node_id IS NOT NULL)
               AND (p.post_title LIKE %s OR catalog.meta_value LIKE %s)
             ORDER BY (catalog.meta_value = %s) DESC, (p.post_title = %s) DESC, p.post_title, p.ID
             LIMIT %d",
            $wpdb->posts,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_CATALOG_ID,
            Schema::table(Schema::TABLE_CELESTIALS),
            Schema::table(Schema::TABLE_NAV_NODES),
            NodeType::System->value,
            Schema::table(Schema::TABLE_USER_NODE),
            $userId,
            CelestialType::Star->value,
            NodeVisibility::Public->value,
            $like,
            $like,
            $query,
            $query,
            $limit,
        ));
        if ($rows === null || $wpdb->last_error !== '') {
            throw new RuntimeException("Could not search visible stars for pilot {$userId}: " . $wpdb->last_error);
        }

        $matches = [];
        foreach ($rows as $row) {
            $matches[] = new StarMatch((int) $row->node_id, $row->catalog_id, $row->post_title === '' ? $row->catalog_id : $row->post_title);
        }
        return $matches;
    }
}

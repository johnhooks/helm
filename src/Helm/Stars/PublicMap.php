<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Database\Schema;
use Helm\Origin\Origin;
use Helm\PostTypes\PostTypeRegistry;

/**
 * Opt-in map for themes. No route or public feed is registered by default.
 */
final class PublicMap
{
    public function __construct(
        private readonly Origin $origin,
    ) {
    }

    public static function registerScript(): void
    {
        $file = HELM_PATH . 'build/public-map.asset.php';
        if (! file_exists($file)) {
            return;
        }

        $asset = include $file;
        wp_register_script(
            'helm-public-map',
            HELM_URL . 'build/public-map.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true],
        );
    }

    /**
     * Player ships grouped by public catalog ID. Waypoints have no public star.
     *
     * @return array<string, int>
     */
    public function shipCountsBySystem(): array
    {
        if (! $this->origin->isInitialized()) {
            return [];
        }

        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT catalog.meta_value AS catalog_id, COUNT(DISTINCT ship.ID) AS ships
             FROM %i state
             JOIN %i ship ON ship.ID = state.ship_post_id
             JOIN %i body ON body.node_id = state.node_id
             JOIN %i star ON star.ID = body.content_id AND star.post_type = body.content_type
             JOIN %i catalog ON catalog.post_id = star.ID
             WHERE ship.post_type = %s AND ship.post_status = 'publish' AND ship.post_author > 0
               AND star.post_type = %s AND star.post_status = 'publish'
               AND catalog.meta_key = %s
             GROUP BY catalog.meta_value",
            Schema::table(Schema::TABLE_SHIP_STATE),
            $wpdb->posts,
            Schema::table(Schema::TABLE_CELESTIALS),
            $wpdb->posts,
            $wpdb->postmeta,
            PostTypeRegistry::POST_TYPE_SHIP,
            PostTypeRegistry::POST_TYPE_STAR,
            PostTypeRegistry::META_STAR_CATALOG_ID,
        ));

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->catalog_id] = (int) $row->ships;
        }

        return $counts;
    }
}

<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Navigation\NodeVisibility;
use Helm\Database\Schema;
use Helm\Origin\Origin;
use Helm\PostTypes\PostTypeRegistry;
use Helm\View\AssetManifest;
use WP_REST_Request;

/**
 * Opt-in map for themes. Catalog IDs are shared across maps and WordPress.
 */
final class PublicMap
{
    public function __construct(
        private readonly Origin $origin,
    ) {
    }

    public static function registerScript(): void
    {
        $asset = AssetManifest::load('public-map');
        if ($asset === null) {
            return;
        }

        wp_register_script(
            'helm-public-map',
            HELM_URL . 'build/public-map.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true],
        );
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function collectionParams(array $params): array
    {
        $params['catalog_id'] = [
            'description' => __('Find a star by its catalog ID.', 'helm'),
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 100,
        ];
        return $params;
    }

    /**
     * Let a theme resolve the real permalink without embedding thousands of URLs.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function filterByCatalogId(array $args, WP_REST_Request $request): array
    {
        if (isset($request['catalog_id'])) {
            $args['meta_query'][] = [
                'key' => PostTypeRegistry::META_STAR_CATALOG_ID,
                'value' => $request['catalog_id'],
            ];
            $args['has_password'] = false;
        }
        return $args;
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
             JOIN %i node ON node.id = state.node_id AND node.visibility = %d
             JOIN %i ship ON ship.ID = state.ship_post_id
             JOIN %i body ON body.node_id = state.node_id
             JOIN %i star ON star.ID = body.content_id AND star.post_type = body.content_type
             JOIN %i catalog ON catalog.post_id = star.ID
             WHERE ship.post_type = %s AND ship.post_status = 'publish' AND ship.post_author > 0
               AND star.post_type = %s AND star.post_status = 'publish'
               AND catalog.meta_key = %s
             GROUP BY catalog.meta_value",
            Schema::table(Schema::TABLE_SHIP_STATE),
            Schema::table(Schema::TABLE_NAV_NODES),
            NodeVisibility::Public->value,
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

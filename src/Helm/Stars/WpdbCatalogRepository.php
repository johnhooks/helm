<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Navigation\NodeVisibility;
use Helm\Celestials\CelestialService;
use Helm\Celestials\CelestialType;
use Helm\Core\ErrorCode;
use Helm\Database\Schema;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Node;
use Helm\Navigation\NodeType;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Stars\Contracts\CatalogRepository;
use RuntimeException;

/**
 * Read the shared sky in one statement so posts, positions and links
 * come from the same database snapshot, independent of object caches.
 */
final readonly class WpdbCatalogRepository implements CatalogRepository
{
    public function __construct(private StarBatchGenerator $generator)
    {
    }

    public function manifest(): array
    {
        return $this->snapshot()->manifest();
    }

    public function snapshot(): CatalogSnapshot
    {
        global $wpdb;

        if ($this->generator->isRunning()) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Wait for star generation to finish.', 'helm'));
        }

        // Left joins keep broken metadata visible. Duplicate rows will fail
        // the encoder's unique post ID check instead of picking a value.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT n.id, n.type, n.x, n.y, n.z, n.created_at,
                    p.ID AS post_id, p.post_title, catalog.meta_value AS catalog_id,
                    spectral.meta_value AS spectral_type, distance.meta_value AS distance_ly,
                    ra.meta_value AS ra, declination.meta_value AS declination,
                    properties.meta_value AS properties
             FROM %i p
             LEFT JOIN %i c ON c.content_id = p.ID AND c.content_type = p.post_type
             LEFT JOIN %i n ON n.id = c.node_id
             LEFT JOIN %i catalog ON catalog.post_id = p.ID AND catalog.meta_key = %s
             LEFT JOIN %i spectral ON spectral.post_id = p.ID AND spectral.meta_key = %s
             LEFT JOIN %i distance ON distance.post_id = p.ID AND distance.meta_key = %s
             LEFT JOIN %i ra ON ra.post_id = p.ID AND ra.meta_key = %s
             LEFT JOIN %i declination ON declination.post_id = p.ID AND declination.meta_key = %s
             LEFT JOIN %i properties ON properties.post_id = p.ID AND properties.meta_key = %s
             WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
               AND ((n.type = %d AND n.visibility = %d) OR n.id IS NULL)",
            $wpdb->posts,
            Schema::table(Schema::TABLE_CELESTIALS),
            Schema::table(Schema::TABLE_NAV_NODES),
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_CATALOG_ID,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_SPECTRAL_TYPE,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_DISTANCE_LY,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_RA,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_DEC,
            $wpdb->postmeta,
            PostTypeRegistry::META_STAR_PROPERTIES,
            CelestialType::Star->value,
            NodeType::System->value,
            NodeVisibility::Public->value,
        ));
        if ($rows === null || $wpdb->last_error !== '') {
            throw new HelmException(
                ErrorCode::StarCatalogInvalid,
                __('Could not read the Origin star catalog.', 'helm'),
                new RuntimeException($wpdb->last_error),
            );
        }

        $nodes = [];
        $stars = [];
        foreach ($rows as $row) {
            if ($row->id === null) {
                throw new HelmException(
                    ErrorCode::StarCatalogInvalid,
                    sprintf(__('Missing navigation node for star %d.', 'helm'), $row->post_id),
                );
            }
            $nodeId = (int) $row->id;
            $nodes[$nodeId] ??= Node::fromRow($row);
            $star = $this->star($row);
            $stars[$nodeId][] = CelestialService::starSummary($star, (int) $row->post_id, $nodeId);
        }

        return CatalogSnapshot::encode($nodes, $stars);
    }

    private function star(object $row): Star
    {
        $properties = $row->properties === null ? [] : maybe_unserialize($row->properties);
        if (
            ! is_array($properties) || ! is_numeric($row->distance_ly) ||
            ! is_numeric($row->ra) || ! is_numeric($row->declination) ||
            $row->spectral_type === null || ($row->catalog_id ?? '') === ''
        ) {
            throw new HelmException(
                ErrorCode::StarCatalogInvalid,
                sprintf(__('Invalid catalog metadata for star %d.', 'helm'), $row->post_id),
            );
        }

        return new Star(
            id: $row->catalog_id,
            name: $row->post_title,
            spectralType: $row->spectral_type,
            distanceLy: (float) $row->distance_ly,
            ra: (float) $row->ra,
            dec: (float) $row->declination,
            properties: $properties,
        );
    }
}

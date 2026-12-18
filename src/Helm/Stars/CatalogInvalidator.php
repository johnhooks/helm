<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Celestials\CelestialType;
use Helm\PostTypes\PostTypeRegistry;
use WP_Post;

/**
 * Advance the catalog revision when a write can change the shared sky.
 */
final class CatalogInvalidator
{
    public function invalidate(): void
    {
        wp_cache_set_last_changed(CachedCatalogRepository::CACHE_GROUP);
    }

    public function postChanged(int $id, WP_Post $post, bool $update, ?WP_Post $before): void
    {
        if ($post->post_type === CelestialType::Star->value || $before?->post_type === CelestialType::Star->value) {
            $this->invalidate();
        }
    }

    public function postDeleted(int $id, WP_Post $post): void
    {
        if ($post->post_type === CelestialType::Star->value) {
            $this->invalidate();
        }
    }

    /**
     * @param int|int[] $metaId Deletions pass every deleted meta ID.
     */
    public function metaChanged(int|array $metaId, int $postId, string $key): void
    {
        $fields = [
            PostTypeRegistry::META_STAR_CATALOG_ID,
            PostTypeRegistry::META_STAR_SPECTRAL_TYPE,
            PostTypeRegistry::META_STAR_DISTANCE_LY,
            PostTypeRegistry::META_STAR_RA,
            PostTypeRegistry::META_STAR_DEC,
            PostTypeRegistry::META_STAR_PROPERTIES,
        ];
        if (in_array($key, $fields, true) && get_post_type($postId) === CelestialType::Star->value) {
            $this->invalidate();
        }
    }
}

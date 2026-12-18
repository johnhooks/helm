<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Origin\Origin;
use Helm\Stars\Contracts\CatalogRepository;

/**
 * A warm manifest read avoids fetching the full catalog from the object cache.
 *
 * @phpstan-import-type Manifest from CatalogSnapshot
 */
final readonly class CachedCatalogRepository implements CatalogRepository
{
    public const string CACHE_GROUP = 'helm_star_catalog';

    public function __construct(
        private CatalogRepository $repository,
        private Origin $origin,
    ) {
    }

    public function manifest(): array
    {
        $revision = wp_cache_get_last_changed(self::CACHE_GROUP);
        $manifest = $this->cachedManifest($revision);

        return $manifest ?? $this->rebuild($revision)->manifest();
    }

    public function snapshot(): CatalogSnapshot
    {
        $revision = wp_cache_get_last_changed(self::CACHE_GROUP);
        $manifest = $this->cachedManifest($revision);
        if ($manifest !== null) {
            $json = wp_cache_get($manifest['sha256'], self::CACHE_GROUP);
            if (is_string($json)) {
                $snapshot = CatalogSnapshot::fromCache($json, $manifest);
                if ($snapshot !== null) {
                    return $snapshot;
                }
            }
        }

        return $this->rebuild($revision);
    }

    /**
     * @return Manifest|null
     */
    private function cachedManifest(string $revision): ?array
    {
        $manifest = wp_cache_get($this->key($revision), self::CACHE_GROUP);
        return is_array($manifest) ? $manifest : null;
    }

    private function key(string $revision): string
    {
        return hash('sha256', $this->origin->config()->id . ':' . CatalogSnapshot::VERSION . ':' . $revision);
    }

    private function rebuild(string $revision): CatalogSnapshot
    {
        $snapshot = $this->repository->snapshot();
        $manifest = $snapshot->manifest();

        // Force a fresh revision read in case another request edited the sky during the query.
        if (wp_cache_get('last_changed', self::CACHE_GROUP, true) !== $revision) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('The star catalog changed during generation.', 'helm'));
        }

        if (
            ! wp_cache_set($manifest['sha256'], $snapshot->json, self::CACHE_GROUP, DAY_IN_SECONDS) ||
            ! wp_cache_set($this->key($revision), $manifest, self::CACHE_GROUP, DAY_IN_SECONDS)
        ) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Cannot cache the star catalog.', 'helm'));
        }

        return $snapshot;
    }
}

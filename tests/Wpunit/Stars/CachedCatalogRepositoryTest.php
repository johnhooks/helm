<?php

declare(strict_types=1);

namespace Tests\Wpunit\Stars;

use Helm\Origin\Origin;
use Helm\Origin\OriginConfig;
use Helm\Stars\CachedCatalogRepository;
use Helm\Stars\CatalogSnapshot;
use Helm\Stars\Contracts\CatalogRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * @covers \Helm\Stars\CachedCatalogRepository
 * @covers \Helm\Stars\CatalogInvalidator
 */
final class CachedCatalogRepositoryTest extends WPTestCase
{
    public function test_only_a_cache_miss_reads_the_underlying_repository(): void
    {
        $snapshot = CatalogSnapshot::encode([], []);
        $source = $this->createMock(CatalogRepository::class);
        $source->expects($this->never())->method('manifest');
        $source->expects($this->exactly(2))->method('snapshot')->willReturn($snapshot);

        $origin = Origin::detached(new OriginConfig('mock-origin', 'test'));
        $repository = new CachedCatalogRepository($source, $origin);
        $this->assertSame($snapshot->manifest(), $repository->manifest());
        $this->assertSame($snapshot->json, $repository->snapshot()->json);

        do_action('helm_stars_generation_complete');
        $this->assertSame($snapshot->json, $repository->snapshot()->json);
        $this->assertSame($snapshot->manifest(), $repository->manifest());
    }

    public function test_each_origin_gets_its_own_manifest_for_the_same_revision(): void
    {
        $source = $this->createMock(CatalogRepository::class);
        $source->expects($this->exactly(2))->method('snapshot')->willReturn(CatalogSnapshot::encode([], []));

        foreach (['alpha', 'beta', 'alpha'] as $id) {
            $origin = Origin::detached(new OriginConfig($id, 'test'));
            $repository = new CachedCatalogRepository($source, $origin);
            $repository->manifest();
        }
    }
}

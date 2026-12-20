<?php

declare(strict_types=1);

namespace Tests\Wpunit\Stars;

use Helm\Celestials\CelestialService;
use Helm\Stars\Star;
use RuntimeException;
use Helm\Stars\StarCatalog;
use Helm\Stars\StarPost;
use Helm\Stars\StarRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Stars\StarRepository
 * @covers \Helm\Stars\StarPost
 *
 * @property WpunitTester $tester
 */
class StarRepositoryTest extends WPTestCase
{
    private StarRepository $repository;
    private StarCatalog $catalog;

    public function _before(): void
    {
        parent::_before();

        $this->repository = helm(StarRepository::class);
        $this->catalog = helm(StarCatalog::class);
    }

    public function test_ship_origin_uses_the_sol_slug_and_its_actual_node(): void
    {
        $this->tester->haveStar(['id' => 'OTHER', 'distanceLy' => 4.0]);
        $sol = $this->repository->save($this->catalog->sol());
        $node = $this->tester->getNodeForStar($sol);
        $this->assertNotSame(1, $node->id);
        $this->assertSame($node->id, helm(CelestialService::class)->solNodeId());

        wp_update_post(['ID' => $sol->postId(), 'post_name' => 'renamed']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('slug "sol"');
        helm(CelestialService::class)->solNodeId();
    }

    public function test_another_star_cannot_take_over_the_starting_location(): void
    {
        $this->tester->haveStar(['id' => 'OTHER', 'name' => 'Sol']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('slug "sol"');
        helm(CelestialService::class)->solNodeId();
    }

    public function test_can_save_star(): void
    {
        $sol = $this->catalog->sol();

        $starPost = $this->repository->save($sol);

        $this->assertInstanceOf(StarPost::class, $starPost);
        $this->assertSame('SOL', $starPost->catalogId());
        $this->assertSame('Sol', $starPost->displayName());
        $this->assertFalse(comments_open($starPost->postId()));
        $this->assertFalse(pings_open($starPost->postId()));
    }

    public function test_guest_can_resolve_a_catalog_id_to_a_public_star_page(): void
    {
        $sol = $this->repository->save($this->catalog->sol());
        $this->tester->haveStar(['id' => 'OTHER_STAR']);
        wp_set_current_user(0);
        $request = new WP_REST_Request('GET', '/wp/v2/stars');
        $request->set_query_params(['catalog_id' => 'SOL', '_fields' => 'link']);
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame([get_permalink($sol->postId())], array_column($response->get_data(), 'link'));
        $this->go_to(get_permalink($sol->postId()));
        $this->assertTrue(is_singular('helm_star'));
        $this->assertSame($sol->postId(), get_queried_object_id());

        wp_update_post(['ID' => $sol->postId(), 'post_password' => 'protected']);
        $this->assertSame([], rest_do_request($request)->get_data());
    }

    public function test_can_get_star_by_catalog_id(): void
    {
        $starPost = $this->tester->haveStar(['id' => 'TEST_STAR_1']);

        $retrieved = $this->repository->get('TEST_STAR_1');

        $this->assertInstanceOf(StarPost::class, $retrieved);
        $this->assertSame('TEST_STAR_1', $retrieved->catalogId());
    }

    public function test_get_returns_null_for_unknown_id(): void
    {
        $starPost = $this->repository->get('UNKNOWN_STAR');

        $this->assertNull($starPost);
    }

    public function test_can_convert_star_post_to_star(): void
    {
        $original = $this->catalog->sol();
        $this->repository->save($original);

        $starPost = $this->repository->get('SOL');
        $star = $starPost->toStar();

        $this->assertInstanceOf(Star::class, $star);
        $this->assertSame($original->id, $star->id);
        $this->assertSame($original->name, $star->name);
        $this->assertSame($original->spectralType, $star->spectralType);
        $this->assertSame($original->distanceLy, $star->distanceLy);
    }

    public function test_save_updates_existing_star(): void
    {
        $sol = $this->catalog->sol();
        $firstPost = $this->repository->save($sol);
        $firstPostId = $firstPost->postId();

        // Save again
        $secondPost = $this->repository->save($sol);

        // Should be same post
        $this->assertSame($firstPostId, $secondPost->postId());
        $this->assertSame(1, $this->repository->count());
    }

    public function test_can_delete_star(): void
    {
        $this->tester->haveStar(['id' => 'DELETE_ME']);

        $result = $this->repository->delete('DELETE_ME');

        $this->assertTrue($result);
        $this->tester->dontSeeStarInDatabase('DELETE_ME');
    }

    public function test_delete_returns_false_for_unknown_id(): void
    {
        $result = $this->repository->delete('UNKNOWN_STAR');

        $this->assertFalse($result);
    }

    public function test_all_returns_all_stars(): void
    {
        $this->tester->haveStars(3, ['id' => 'BULK']);

        $all = $this->repository->all();

        $this->assertCount(3, $all);
        foreach ($all as $starPost) {
            $this->assertInstanceOf(StarPost::class, $starPost);
        }
    }

    public function test_in_range_filters_by_distance(): void
    {
        $this->tester->haveStar(['id' => 'NEAR', 'distanceLy' => 2.0]);
        $this->tester->haveStar(['id' => 'FAR', 'distanceLy' => 50.0]);

        $nearby = $this->repository->inRange(5.0);
        $all = $this->repository->inRange(100.0);

        $this->assertCount(1, $nearby);
        $this->assertSame('NEAR', $nearby[0]->catalogId());
        $this->assertCount(2, $all);
    }

    public function test_by_spectral_class_filters_correctly(): void
    {
        $this->tester->haveStar(['id' => 'G_STAR', 'spectralType' => 'G2V']);
        $this->tester->haveStar(['id' => 'A_STAR', 'spectralType' => 'A1V']);

        $gClass = $this->repository->bySpectralClass('G');
        $aClass = $this->repository->bySpectralClass('A');

        $this->assertCount(1, $gClass);
        $this->assertSame('G_STAR', $gClass[0]->catalogId());

        $this->assertCount(1, $aClass);
        $this->assertSame('A_STAR', $aClass[0]->catalogId());
    }

    public function test_count_returns_correct_number(): void
    {
        $this->assertSame(0, $this->repository->count());

        $this->tester->haveStar(['id' => 'COUNT_1']);
        $this->assertSame(1, $this->repository->count());

        $this->tester->haveStar(['id' => 'COUNT_2']);
        $this->assertSame(2, $this->repository->count());
    }

    public function test_exists_returns_correct_boolean(): void
    {
        $this->assertFalse($this->repository->exists('EXISTS_TEST'));

        $this->tester->haveStar(['id' => 'EXISTS_TEST']);

        $this->assertTrue($this->repository->exists('EXISTS_TEST'));
        $this->assertFalse($this->repository->exists('UNKNOWN'));
    }

    public function test_star_properties_are_preserved(): void
    {
        $starPost = $this->tester->haveStar([
            'id' => 'PROPS_TEST',
            'spectralType' => 'K5V',
            'distanceLy' => 12.5,
            'ra' => 45.6,
            'dec' => -12.3,
            'properties' => ['luminosity_solar' => 0.5],
        ]);

        $retrieved = $this->repository->get('PROPS_TEST');
        $star = $retrieved->toStar();

        $this->assertSame(45.6, $star->ra);
        $this->assertSame(-12.3, $star->dec);
        $this->assertSame(0.5, $star->luminosity());
    }

    // =========================================================================
    // Navigation Integration Tests
    // =========================================================================

    public function test_saving_star_creates_nav_node(): void
    {
        // Create a star
        $starPost = $this->tester->haveStar([
            'id' => 'NAV_TEST_1',
            'distanceLy' => 10.0,
            'ra' => 45.0,
            'dec' => 30.0,
        ]);

        // Should have created a corresponding nav_node
        $node = $this->tester->getNodeForStar($starPost);

        $this->assertNotNull($node, 'Nav node should be created when star is saved');
        $this->assertTrue($node->isSystem());
        $this->assertFalse($node->isWaypoint());
    }

    public function test_nav_node_has_correct_coordinates(): void
    {
        // Star at RA=90°, Dec=0°, Distance=10 ly
        // Should be at (0, 10, 0)
        $starPost = $this->tester->haveStar([
            'id' => 'NAV_COORD_TEST',
            'distanceLy' => 10.0,
            'ra' => 90.0,
            'dec' => 0.0,
        ]);

        $node = $this->tester->getNodeForStar($starPost);

        $this->assertNotNull($node);
        $this->assertEqualsWithDelta(0.0, $node->x, 0.0001);
        $this->assertEqualsWithDelta(10.0, $node->y, 0.0001);
        $this->assertEqualsWithDelta(0.0, $node->z, 0.0001);
    }

    public function test_sol_nav_node_is_at_origin(): void
    {
        $sol = $this->catalog->sol();
        $solPost = $this->repository->save($sol);

        $node = $this->tester->getNodeForStar($solPost);

        $this->assertNotNull($node);
        $this->assertSame(0.0, $node->x);
        $this->assertSame(0.0, $node->y);
        $this->assertSame(0.0, $node->z);
    }

    public function test_saving_same_star_twice_does_not_duplicate_nav_node(): void
    {
        $star = new Star(
            id: 'NAV_DUP_TEST',
            name: null,
            spectralType: 'G2V',
            distanceLy: 5.0,
            ra: 0.0,
            dec: 0.0,
        );

        // Save twice
        $starPost1 = $this->repository->save($star);
        $starPost2 = $this->repository->save($star);

        // Should be same post
        $this->assertSame($starPost1->postId(), $starPost2->postId());

        // Should only have one nav_node
        $node1 = $this->tester->getNodeForStar($starPost1);
        $node2 = $this->tester->getNodeForStar($starPost2);

        $this->assertNotNull($node1);
        $this->assertSame($node1->id, $node2->id, 'Second save should not create duplicate nav_node');
    }

    public function test_multiple_stars_create_separate_nav_nodes(): void
    {
        $star1Post = $this->tester->haveStar([
            'id' => 'MULTI_NAV_1',
            'distanceLy' => 5.0,
            'ra' => 0.0,
            'dec' => 0.0,
        ]);

        $star2Post = $this->tester->haveStar([
            'id' => 'MULTI_NAV_2',
            'distanceLy' => 10.0,
            'ra' => 90.0,
            'dec' => 0.0,
        ]);

        $node1 = $this->tester->getNodeForStar($star1Post);
        $node2 = $this->tester->getNodeForStar($star2Post);

        $this->assertNotNull($node1);
        $this->assertNotNull($node2);
        $this->assertNotSame($node1->id, $node2->id);

        // Verify they have different coordinates
        $this->assertEqualsWithDelta(5.0, $node1->x, 0.0001);
        $this->assertEqualsWithDelta(0.0, $node2->x, 0.0001);
        $this->assertEqualsWithDelta(10.0, $node2->y, 0.0001);
    }

    public function test_find_by_post_ids_returns_multiple_stars(): void
    {
        $star1 = $this->tester->haveStar(['id' => 'BATCH_1']);
        $star2 = $this->tester->haveStar(['id' => 'BATCH_2']);
        $star3 = $this->tester->haveStar(['id' => 'BATCH_3']);

        $result = $this->repository->findByPostIds([
            $star1->postId(),
            $star2->postId(),
            $star3->postId(),
        ]);

        $this->assertCount(3, $result);
        $this->assertArrayHasKey($star1->postId(), $result);
        $this->assertArrayHasKey($star2->postId(), $result);
        $this->assertArrayHasKey($star3->postId(), $result);
    }

    public function test_find_by_post_ids_returns_indexed_by_post_id(): void
    {
        $star1 = $this->tester->haveStar(['id' => 'INDEX_1']);
        $star2 = $this->tester->haveStar(['id' => 'INDEX_2']);

        $result = $this->repository->findByPostIds([
            $star1->postId(),
            $star2->postId(),
        ]);

        $this->assertSame($star1->postId(), $result[$star1->postId()]->postId());
        $this->assertSame($star2->postId(), $result[$star2->postId()]->postId());
    }

    public function test_find_by_post_ids_returns_empty_for_empty_input(): void
    {
        $result = $this->repository->findByPostIds([]);

        $this->assertEmpty($result);
    }

    public function test_find_by_post_ids_skips_nonexistent_ids(): void
    {
        $star = $this->tester->haveStar(['id' => 'SKIP_TEST']);

        $result = $this->repository->findByPostIds([
            $star->postId(),
            99999,
            88888,
        ]);

        $this->assertCount(1, $result);
        $this->assertArrayHasKey($star->postId(), $result);
    }

    public function test_find_by_post_ids_preserves_star_data(): void
    {
        $star = $this->tester->haveStar([
            'id' => 'PRESERVE_TEST',
            'name' => 'Test Star',
            'spectralType' => 'K5V',
            'distanceLy' => 12.5,
        ]);

        $result = $this->repository->findByPostIds([$star->postId()]);

        $this->assertCount(1, $result);
        $retrieved = $result[$star->postId()];
        $this->assertSame('Test Star', $retrieved->displayName());
        $this->assertSame('PRESERVE_TEST', $retrieved->catalogId());
    }
}

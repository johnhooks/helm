<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use Helm\Celestials\CelestialRepository;
use Helm\Celestials\CelestialType;
use Helm\Database\Schema;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Node;
use Helm\Navigation\NodeType;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Rest\CatalogController;
use Helm\Stars\Contracts\CatalogRepository;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Rest\CatalogController
 * @covers \Helm\Stars\CatalogInvalidator
 *
 * @property WpunitTester $tester
 */
class CatalogControllerTest extends WPRestApiTestCase
{
    private CatalogController $controller;
    private bool $persistent;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->controller = helm(CatalogController::class);
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        // Use the test process's in-memory cache to exercise the persistent path.
        $this->persistent = (bool) wp_using_ext_object_cache();
        wp_using_ext_object_cache(true);
        do_action('helm_star_catalog_changed');
    }

    public function tear_down(): void
    {
        wp_using_ext_object_cache($this->persistent);
        parent::tear_down();
    }

    public function test_manifest_advertises_metadata_and_only_authenticated_requests_get_the_bytes(): void
    {
        $this->tester->haveStar(['name' => 'Hélios / β']);
        $snapshot = helm(CatalogRepository::class)->snapshot();
        $digest = $snapshot->manifest()['sha256'];
        $route = '/helm/v1/star-catalog/' . $digest;
        $this->assertEquals($snapshot->manifest() + [
            'origin' => 'test-origin',
            'url' => rest_url(ltrim($route, '/')),
        ], $this->controller->manifest());

        $request = new WP_REST_Request('GET', $route);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
        ob_start();
        $served = apply_filters('rest_pre_serve_request', false, $response, $request, rest_get_server());
        $output = ob_get_clean();
        $this->assertTrue($served);
        $this->assertSame($snapshot->json, $output);
        $this->assertFalse($this->controller->serve(false, $response, new WP_REST_Request('GET', '/helm/v1/nodes')));

        wp_set_current_user(0);
        $this->assertSame(401, rest_do_request(new WP_REST_Request('GET', $route))->get_status());
    }

    public function test_missing_or_damaged_payload_rebuilds_only_when_needed(): void
    {
        $this->tester->haveStar();
        $first = $this->controller->manifest();
        $digest = $first['sha256'];
        $route = '/helm/v1/star-catalog/' . $digest;
        $json = rest_do_request(new WP_REST_Request('GET', $route))->get_data();
        $this->assertSame($digest, hash('sha256', $json));

        wp_cache_delete($digest, 'helm_star_catalog');
        $this->assertSame($first, $this->controller->manifest());
        $this->assertFalse(wp_cache_get($digest, 'helm_star_catalog'));
        $this->assertSame($json, rest_do_request(new WP_REST_Request('GET', $route))->get_data());
        wp_cache_set($digest, 'broken', 'helm_star_catalog');
        $this->assertSame($json, rest_do_request(new WP_REST_Request('GET', $route))->get_data());
    }

    public function test_unrelated_changes_do_not_rebuild_the_catalog(): void
    {
        $this->tester->haveStar();
        $manifest = $this->controller->manifest();
        $version = wp_cache_get_last_changed('helm_star_catalog');
        $nodes = helm(NodeRepository::class);
        $waypoint = $nodes->create(2.0, 0.0, 1.0, NodeType::Waypoint);
        $nodes->delete($waypoint->id);
        self::factory()->post->create(['post_type' => PostTypeRegistry::POST_TYPE_SHIP]);
        $this->assertSame($version, wp_cache_get_last_changed('helm_star_catalog'));
        $this->assertSame($manifest, $this->controller->manifest());
    }

    public function test_edits_and_removal_revoke_the_previous_url(): void
    {
        $star = $this->tester->haveStar();
        $previous = $this->controller->manifest();
        $this->tester->haveStar();
        $added = $this->controller->manifest();
        $this->assertSame(2, $added['stars']);
        $this->assertNotSame($previous['url'], $added['url']);

        wp_update_post(['ID' => $star->postId(), 'post_title' => 'New name']);
        $renamed = $this->controller->manifest();
        $this->assertNotSame($added['url'], $renamed['url']);
        update_post_meta($star->postId(), PostTypeRegistry::META_STAR_SPECTRAL_TYPE, 'M1V');
        $edited = $this->controller->manifest();
        $this->assertNotSame($renamed['url'], $edited['url']);

        wp_update_post(['ID' => $star->postId(), 'post_status' => 'private']);
        $this->assertSame(1, $this->controller->manifest()['stars']);
        $route = '/helm/v1/star-catalog/' . $edited['sha256'];
        $this->assertSame(404, rest_do_request(new WP_REST_Request('GET', $route))->get_status());
    }

    public function test_system_move_and_broken_link_invalidate_the_previous_version(): void
    {
        $star = $this->tester->haveStar();
        $node = $this->tester->getNodeForStar($star);
        $before = $this->controller->manifest();
        helm(NodeRepository::class)->save(new Node($node->id, 4, 5, 6, NodeType::System));
        $after = $this->controller->manifest();
        $this->assertNotSame($before['url'], $after['url']);

        $links = helm(CelestialRepository::class);
        $links->unlink($node->id, CelestialType::Star, $star->postId());
        $this->assertNull($this->controller->manifest());
        $request = new WP_REST_Request('GET', '/helm/v1/star-catalog/' . $after['sha256']);
        $this->assertSame(404, rest_do_request($request)->get_status());
        $links->link($node->id, CelestialType::Star, $star->postId());
        $this->assertSame($after, $this->controller->manifest());
    }

    public function test_a_change_during_the_query_prevents_publication(): void
    {
        $this->tester->haveStar();
        $invalidate = static function (string $sql): string {
            if (str_contains($sql, Schema::table(Schema::TABLE_NAV_NODES))) {
                do_action('helm_star_catalog_changed');
            }
            return $sql;
        };
        add_filter('query', $invalidate);
        try {
            $this->assertNull($this->controller->manifest());
        } finally {
            remove_filter('query', $invalidate);
        }
        $this->assertSame(1, $this->controller->manifest()['stars']);
    }

    public function test_no_persistent_cache_leaves_the_existing_node_api_available(): void
    {
        wp_using_ext_object_cache(false);
        $this->tester->haveStar();
        $this->assertNull($this->controller->manifest());
        $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/helm/v1/nodes'))->get_status());
    }
}

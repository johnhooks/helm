<?php

declare(strict_types=1);

namespace Tests\Wpunit\Stars;

use Helm\Celestials\CelestialRepository;
use Helm\Celestials\CelestialType;
use Helm\Core\ErrorCode;
use Helm\Database\Schema;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\PostTypes\PostTypeRegistry;
use Helm\Stars\CatalogExport;
use Helm\Stars\CatalogSnapshot;
use Helm\Stars\Contracts\CatalogRepository;
use Helm\Stars\PublicMap;
use Helm\Stars\StarBatchGenerator;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Stars\WpdbCatalogRepository
 * @covers \Helm\Stars\CatalogExport
 *
 * @property WpunitTester $tester
 */
class CatalogExportTest extends WPRestApiTestCase
{
    private CatalogExport $export;
    private string $path;

    public function set_up(): void
    {
        parent::set_up();

        $this->export = helm(CatalogExport::class);
        $this->path = wp_tempnam('catalog.json');
    }

    public function tear_down(): void
    {
        wp_delete_file($this->path);
        parent::tear_down();
    }

    public function test_repeated_exports_match_rest_for_a_binary_system(): void
    {
        $primary = $this->tester->haveStar([
            'id' => 'HEL_A',
            'name' => 'Hélios',
            'properties' => ['system_id' => 'HEL', 'mass_solar' => 1.23],
        ]);
        $companion = $this->tester->haveStar([
            'id' => 'HEL_B',
            'distanceLy' => 10.125,
            'properties' => ['system_id' => 'HEL', 'is_primary' => false, 'radius_solar' => 0.57],
        ]);
        $node = $this->tester->getNodeForStar($primary);
        $this->assertSame($node->id, $this->tester->getNodeForStar($companion)->id);

        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $request = new WP_REST_Request('GET', '/helm/v1/nodes');
        $request->set_param('_embed', 'helm:stars');
        $request->set_param('include', [$node->id]);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $stars = $response->get_data()[0]['_embedded']['helm:stars'];
        $expected = CatalogSnapshot::encode([$node], [$node->id => $stars]);

        $snapshot = $this->export->build($this->path);
        $this->assertSame(1, $snapshot->systems);
        $this->assertSame(2, $snapshot->stars);
        $this->assertSame($expected->json, file_get_contents($this->path));
        $this->assertSame($expected->manifest(), $this->export->build($this->path)->manifest());
        $this->assertSame($expected->json, $this->export->validate($this->path)->json);
    }

    public function test_only_visible_stars_and_their_systems_enter_the_catalog(): void
    {
        $visible = $this->tester->haveStar(['id' => 'VISIBLE', 'properties' => ['system_id' => 'PAIR']]);
        $expected = $this->export->build($this->path);
        $this->assertSame(1, $expected->stars);
        $this->assertSame(1, $expected->systems);

        global $wpdb;
        $private = $this->tester->haveStar(['id' => 'PRIVATE_SYSTEM']);
        $node = $this->tester->getNodeForStar($private);
        $wpdb->update(Schema::table(Schema::TABLE_NAV_NODES), ['visibility' => NodeVisibility::Hidden->value], ['id' => $node->id]);
        $hidden = $this->tester->haveStar(['id' => 'HIDDEN', 'properties' => ['system_id' => 'PAIR']]);
        wp_update_post(['ID' => $hidden->postId(), 'post_status' => 'private']);
        $draft = $this->tester->haveStar(['id' => 'DRAFT']);
        wp_update_post(['ID' => $draft->postId(), 'post_status' => 'draft']);
        $protected = $this->tester->haveStar(['id' => 'PROTECTED']);
        wp_update_post(['ID' => $protected->postId(), 'post_password' => 'protected']);
        helm(NodeRepository::class)->create(2.0, 1.0, 0.0, NodeType::Waypoint);
        helm(NodeRepository::class)->create(4.0, 1.0, 0.0, NodeType::System);
        $this->assertSame($expected->json, $this->export->validate($this->path)->json);

        wp_trash_post($visible->postId());
        $this->assertSame(CatalogSnapshot::encode([], [])->json, $this->export->build($this->path)->json);
    }

    public function test_public_ship_counts_omit_a_hidden_system(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'PRESENCE']);
        $node = $this->tester->getNodeForStar($star);
        $this->tester->haveShip(['node_id' => $node->id]);
        $map = helm(PublicMap::class);
        $this->assertSame(['PRESENCE' => 1], $map->shipCountsBySystem());
        $wpdb->update(Schema::table(Schema::TABLE_NAV_NODES), ['visibility' => NodeVisibility::Hidden->value], ['id' => $node->id]);
        $this->assertSame([], $map->shipCountsBySystem());
    }

    public function test_validation_detects_edits_without_replacing_the_file(): void
    {
        $star = $this->tester->haveStar();
        $before = $this->export->build($this->path);
        wp_update_post(['ID' => $star->postId(), 'post_title' => 'Renamed']);
        $this->expectException(HelmException::class);
        try {
            $this->export->validate($this->path);
        } finally {
            $this->assertSame($before->json, file_get_contents($this->path));
        }
    }

    public function test_invalid_metadata_preserves_the_previous_export(): void
    {
        $this->tester->haveStar();
        $before = $this->export->build($this->path);
        $broken = $this->tester->haveStar();
        delete_post_meta($broken->postId(), PostTypeRegistry::META_STAR_CATALOG_ID);
        $this->assertRejectedBuild($before);
    }

    public function test_a_missing_system_link_cannot_silently_drop_a_published_star(): void
    {
        $star = $this->tester->haveStar();
        $before = $this->export->build($this->path);
        helm(CelestialRepository::class)->deleteByContent(CelestialType::Star, $star->postId());
        $this->assertRejectedBuild($before);
    }

    public function test_export_checks_the_database_even_when_the_bridge_has_a_cached_snapshot(): void
    {
        global $wpdb;

        $this->tester->haveOrigin();
        $star = $this->tester->haveStar();
        $repository = helm(CatalogRepository::class);
        $before = $repository->snapshot();
        $this->assertSame($before->json, $this->export->build($this->path)->json);

        // Simulate an import that bypassed the WordPress post hooks.
        $wpdb->update($wpdb->posts, ['post_title' => 'Imported'], ['ID' => $star->postId()]);
        $this->assertSame($before->json, $repository->snapshot()->json);

        try {
            $this->export->validate($this->path);
            $this->fail('An outdated export should not pass validation.');
        } catch (HelmException $error) {
            $this->assertSame(ErrorCode::StarCatalogInvalid, $error->errorCode);
        }

        $after = $this->export->build($this->path);
        $this->assertNotSame($before->sha256, $after->sha256);
        do_action('helm_star_catalog_changed');
        $this->assertSame($after->json, $repository->snapshot()->json);
    }

    public function test_active_seed_cannot_replace_the_file_with_an_incomplete_sky(): void
    {
        $this->tester->haveStar();
        $before = $this->export->build($this->path);
        update_option(StarBatchGenerator::OPTION_PROGRESS, ['status' => 'processing']);
        $this->assertRejectedBuild($before);
    }

    public function test_failed_query_cannot_replace_the_file_with_an_empty_sky(): void
    {
        global $wpdb;

        $this->tester->haveStar();
        $before = $this->export->build($this->path);
        $table = Schema::table(Schema::TABLE_NAV_NODES);
        $fail = static fn (string $sql): string => str_replace($table, $table . '_missing', $sql);
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $this->assertRejectedBuild($before);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
    }

    private function assertRejectedBuild(CatalogSnapshot $before): void
    {
        try {
            $this->export->build($this->path);
            $this->fail('Expected a failed catalog export.');
        } catch (HelmException $error) {
            $this->assertSame(ErrorCode::StarCatalogInvalid, $error->errorCode);
        }
        $this->assertSame($before->json, file_get_contents($this->path));
    }
}

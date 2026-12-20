<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\Node;
use Helm\Navigation\NodeVisibility;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\SearchStars
 * @covers \Helm\Stars\WpdbStarSearchRepository
 * @property WpunitTester $tester
 */
class SearchStarsTest extends WPTestCase
{
    public function test_search_restricts_exact_names_ids_and_truncation_to_visible_stars(): void
    {
        $this->tester->haveOrigin();
        $pilot = self::factory()->user->create();
        $other = self::factory()->user->create();
        $star = $this->tester->haveStar(['id' => 'FAR_31', 'name' => 'Tern', 'distanceLy' => 70.0]);
        $twin = $this->tester->haveStar(['id' => 'FAR_32', 'name' => 'Tern Minor', 'distanceLy' => 72.0]);
        $node = $this->tester->getNodeForStar($star);
        $visible = $this->tester->getNodeForStar($twin);
        helm(NodeRepository::class)->save(new Node(
            $node->id,
            $node->x,
            $node->y,
            $node->z,
            $node->type,
            $node->hash,
            visibility: NodeVisibility::Hidden
        ));
        $known = helm(UserNodeRepository::class);
        $known->upsert($pilot, $node->id);
        wp_set_current_user($pilot);
        $search = wp_get_ability('helm/search-stars');
        $first = $search->execute(['query' => 'tern', 'limit' => 1]);
        $this->assertSame($node->id, $first['stars'][0]['node_id']);
        $this->assertTrue($first['has_more']);
        $matches = $search->execute(['query' => 'FAR_3']);
        $this->assertSame(['FAR_31', 'FAR_32'], array_column($matches['stars'], 'catalog_id'));
        $this->assertSame($matches, $search->execute(['query' => 'FAR_3']));
        $this->assertSame([], $search->execute(['query' => 'FAR%3'])['stars']);

        wp_set_current_user($other);
        $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/search-stars/run');
        $request->set_param('input', ['query' => 'Tern', 'limit' => 1]);
        $result = rest_do_request($request)->get_data();
        $this->assertFalse($result['has_more']);
        $this->assertSame([$visible->id], array_column($result['stars'], 'node_id'));
        $this->assertSame([], $search->execute(['query' => 'FAR_31'])['stars']);
        $this->assertNull($known->get($other, $node->id));
        $request->set_param('input', ['query' => '   ']);
        $this->assertSame(400, rest_do_request($request)->get_status());
    }
}
